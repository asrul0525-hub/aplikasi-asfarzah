<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\OwnerTransferStatus;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderRefundService
{
    /**
     * Process a full or partial paid order cancellation and refund atomically.
     *
     * @param  array<int, array{order_item_id: int|string, quantity: int|string}>  $itemsToCancel
     */
    public function refundOrder(
        Order $order,
        array $itemsToCancel,
        RefundMethod $refundMethod,
        string $reason,
        string $cashierName,
        ?User $actor = null
    ): OrderRefund {
        $trimmedCashier = trim($cashierName);
        if ($trimmedCashier === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Isi Nama Kasir Jaga terlebih dahulu sebelum memproses pembatalan atau refund.',
            ]);
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        if ($itemsToCancel === []) {
            throw ValidationException::withMessages([
                'items' => 'Pilih minimal satu item pesanan untuk dibatalkan.',
            ]);
        }

        $requestedByItemId = [];
        foreach ($itemsToCancel as $entry) {
            if (! is_array($entry)) {
                throw ValidationException::withMessages([
                    'items' => 'Daftar item dan jumlah pembatalan harus berupa bilangan bulat positif.',
                ]);
            }

            $orderItemId = $this->parsePositiveInt($entry['order_item_id'] ?? null);
            $quantity = $this->parsePositiveInt($entry['quantity'] ?? null);

            if ($orderItemId === null || $quantity === null) {
                throw ValidationException::withMessages([
                    'items' => 'Daftar item dan jumlah pembatalan harus berupa bilangan bulat positif.',
                ]);
            }

            $requestedByItemId[$orderItemId] = ($requestedByItemId[$orderItemId] ?? 0) + $quantity;
        }

        return DB::transaction(function () use (
            $order,
            $requestedByItemId,
            $refundMethod,
            $trimmedReason,
            $trimmedCashier,
            $actor
        ): OrderRefund {
            // Lock order first, then ordered order_items to enforce strict InnoDB lock ordering.
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOrder->status, [
                OrderStatus::Dibayar,
                OrderStatus::DicetakDapur,
                OrderStatus::SelesaiDiantar,
            ], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan yang sudah lunas yang dapat dibatalkan atau di-refund.',
                ]);
            }

            $statusBeforeRefund = $lockedOrder->status;

            $orderItems = OrderItem::query()
                ->where('order_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $totalRefundAmount = 0;
            $lineAdjustments = [];
            $auditItems = [];

            foreach ($requestedByItemId as $orderItemId => $cancelQty) {
                if (! $orderItems->has($orderItemId)) {
                    throw ValidationException::withMessages([
                        'items' => 'Item pesanan tidak ditemukan pada transaksi ini.',
                    ]);
                }

                /** @var OrderItem $item */
                $item = $orderItems->get($orderItemId);
                $remaining = (int) $item->quantity - (int) $item->cancelled_quantity;

                if ($cancelQty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah pembatalan untuk {$item->menu_name_snapshot} melebihi sisa porsi aktif ({$remaining}).",
                    ]);
                }

                $lineAmount = $cancelQty * (int) $item->unit_price_snapshot;
                $totalRefundAmount += $lineAmount;

                $lineAdjustments[] = [
                    'item' => $item,
                    'cancel_qty' => $cancelQty,
                    'line_amount' => $lineAmount,
                ];

                $auditItems[] = [
                    'order_item_id' => $item->id,
                    'menu_name' => $item->menu_name_snapshot,
                    'cancelled_quantity' => $cancelQty,
                    'unit_price' => (int) $item->unit_price_snapshot,
                    'refund_amount' => $lineAmount,
                ];
            }

            if (
                $totalRefundAmount <= 0
                || ((int) $lockedOrder->refunded_amount + $totalRefundAmount) > (int) $lockedOrder->total_amount
            ) {
                throw ValidationException::withMessages([
                    'items' => 'Nominal pengembalian dana melebihi sisa tagihan aktif pesanan.',
                ]);
            }

            foreach ($lineAdjustments as $adjustment) {
                /** @var OrderItem $item */
                $item = $adjustment['item'];
                $item->cancelled_quantity = (int) $item->cancelled_quantity + $adjustment['cancel_qty'];
                $item->save();
            }

            $remainingActiveQty = $orderItems->sum(
                static fn (OrderItem $item): int => max(0, (int) $item->quantity - (int) $item->cancelled_quantity)
            );

            $isFullCancellation = ($remainingActiveQty === 0);
            $refundType = $isFullCancellation ? RefundType::Full : RefundType::Partial;

            $refund = OrderRefund::create([
                'order_id' => $lockedOrder->id,
                'refund_type' => $refundType,
                'refund_method' => $refundMethod,
                'refund_amount' => $totalRefundAmount,
                'reason' => $trimmedReason,
                'cashier_name_snapshot' => $trimmedCashier,
                'owner_transfer_status' => $refundMethod === RefundMethod::OwnerTransfer
                    ? OwnerTransferStatus::Pending
                    : null,
                'transferred_at' => null,
                'transferred_by_user_id' => null,
            ]);

            foreach ($lineAdjustments as $adjustment) {
                OrderRefundItem::create([
                    'order_refund_id' => $refund->id,
                    'order_item_id' => $adjustment['item']->id,
                    'cancelled_quantity' => $adjustment['cancel_qty'],
                    'refund_amount' => $adjustment['line_amount'],
                ]);
            }

            $lockedOrder->refunded_amount = (int) $lockedOrder->refunded_amount + $totalRefundAmount;
            $lockedOrder->cashier_name_snapshot = $trimmedCashier;
            if ($isFullCancellation) {
                $lockedOrder->status = OrderStatus::Dibatalkan;
            }
            $lockedOrder->save();

            OrderAuditLog::create([
                'order_id' => $lockedOrder->id,
                'action' => $isFullCancellation ? 'order_refunded_full' : 'order_refunded_partial',
                'actor_user_id' => $actor?->id,
                'cashier_name_snapshot' => $trimmedCashier,
                'reason' => $trimmedReason,
                'metadata' => [
                    'order_refund_id' => $refund->id,
                    'refund_type' => $refundType->value,
                    'refund_method' => $refundMethod->value,
                    'refund_amount' => $totalRefundAmount,
                    'order_status_before' => $statusBeforeRefund->value,
                    'order_status_after' => $lockedOrder->status->value,
                    'items' => $auditItems,
                ],
            ]);

            $refund->load(['order.diningTable', 'order.items', 'order.latestPayment', 'items.orderItem']);
            $refund->requiresKitchenCorrection = ($statusBeforeRefund === OrderStatus::DicetakDapur);

            return $refund;
        }, 3);
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            return $parsed !== false ? $parsed : null;
        }

        return null;
    }
}
