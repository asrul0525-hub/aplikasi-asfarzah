<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\DuplicateKitchenPrintException;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KitchenPrintService
{
    /**
     * Atomically lock and transition a paid order to DICETAK_DAPUR on its initial kitchen print.
     */
    public function markPrintedToKitchen(Order $order, string $cashierName, ?User $actor = null): Order
    {
        $cashier = $this->normalizeCashierName($cashierName);

        return DB::transaction(function () use ($order, $cashier): Order {
            $now = now()->toImmutable();
            $affected = Order::query()
                ->whereKey($order->id)
                ->where('status', OrderStatus::Dibayar)
                ->update([
                    'status' => OrderStatus::DicetakDapur->value,
                    'printed_at' => $now,
                    'cashier_name_snapshot' => $cashier,
                    'updated_at' => $now,
                ]);

            if ($affected === 0) {
                $fresh = Order::query()
                    ->with(['diningTable', 'items', 'latestPayment'])
                    ->lockForUpdate()
                    ->findOrFail($order->id);

                if ($fresh->status === OrderStatus::DicetakDapur) {
                    throw new DuplicateKitchenPrintException(
                        'Pesanan ini sudah dicetak ke dapur. Gunakan tombol "Cetak Ulang" jika perlu mencetak ulang.',
                        $fresh
                    );
                }

                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan berstatus DIBAYAR yang dapat dicetak pertama kali ke dapur.',
                ]);
            }

            return Order::query()
                ->with(['diningTable', 'items', 'latestPayment'])
                ->findOrFail($order->id);
        }, 3);
    }

    /**
     * Record an audit log entry whenever an already-printed order ticket is reprinted.
     */
    public function recordReprint(Order $order, string $cashierName, ?User $actor = null): OrderAuditLog
    {
        $cashier = $this->normalizeCashierName($cashierName);

        return DB::transaction(function () use ($order, $cashier, $actor): OrderAuditLog {
            $locked = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::DicetakDapur, OrderStatus::SelesaiDiantar], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Cetak ulang slip dapur hanya tersedia untuk pesanan yang sudah pernah dicetak ke dapur.',
                ]);
            }

            return OrderAuditLog::create([
                'order_id' => $locked->id,
                'action' => 'kitchen_ticket_reprinted',
                'actor_user_id' => $actor?->id,
                'cashier_name_snapshot' => $cashier,
                'reason' => 'Cetak ulang slip dapur oleh kasir',
                'metadata' => [
                    'order_code' => $locked->order_code,
                    'queue_number' => $locked->queue_number,
                    'status' => $locked->status->value,
                ],
            ]);
        }, 3);
    }

    /**
     * Mark an active paid/cooking order as served and persist served_at timestamp.
     */
    public function markServed(Order $order, string $cashierName, ?User $actor = null): Order
    {
        $cashier = $this->normalizeCashierName($cashierName);

        return DB::transaction(function () use ($order, $cashier): Order {
            $locked = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === OrderStatus::SelesaiDiantar) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan ini sudah ditandai selesai diantar.',
                ]);
            }

            if (! in_array($locked->status, [OrderStatus::DicetakDapur, OrderStatus::Dibayar], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan aktif yang sudah lunas yang dapat ditandai sudah diantar.',
                ]);
            }

            $locked->forceFill([
                'status' => OrderStatus::SelesaiDiantar,
                'served_at' => now()->toImmutable(),
                'cashier_name_snapshot' => $cashier,
            ])->save();

            return $locked->fresh(['diningTable', 'items', 'latestPayment']) ?? $locked;
        }, 3);
    }

    private function normalizeCashierName(string $cashierName): string
    {
        $cashier = trim($cashierName);

        if ($cashier === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Nama Kasir Jaga wajib diisi.',
            ]);
        }

        return $cashier;
    }
}
