<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierPaymentService
{
    public function __construct(
        private readonly OrderCreationService $orderCreationService,
        private readonly QueueNumberService $queueNumberService,
        private readonly MidtransService $midtransService,
        private readonly SettingsService $settingsService
    ) {}

    /**
     * Confirm a cash payment for an awaiting-cash order, compute change, and assign queue number.
     */
    public function confirmCashPayment(Order $order, int $cashReceived, string $cashierName): Order
    {
        $cashier = $this->normalizeCashierName($cashierName);

        return DB::transaction(function () use ($order, $cashReceived, $cashier): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== OrderStatus::MenungguTunai || $lockedOrder->queue_number !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan Menunggu Tunai yang dapat dikonfirmasi pembayarannya.',
                ]);
            }

            if ($cashReceived < (int) $lockedOrder->total_amount) {
                throw ValidationException::withMessages([
                    'cash_received' => 'Nominal uang tunai diterima kurang dari total tagihan.',
                ]);
            }

            $changeAmount = $cashReceived - (int) $lockedOrder->total_amount;
            $paidAt = now()->toImmutable();

            $pendingPayment = $this->lockLatestPendingPayment($lockedOrder);

            $this->persistPaidPayment($pendingPayment, $lockedOrder, [
                'method' => PaymentMethod::Cash,
                'fallback_channel' => null,
                'status' => PaymentStatus::Paid,
                'amount' => $lockedOrder->total_amount,
                'cash_received' => $cashReceived,
                'change_amount' => $changeAmount,
                'cashier_name_snapshot' => $cashier,
                'paid_at' => $paidAt,
            ]);

            $lockedOrder->forceFill([
                'cashier_name_snapshot' => $cashier,
            ])->save();

            return $this->queueNumberService->assignQueueNumber($lockedOrder, $paidAt);
        }, 3);
    }

    /**
     * Confirm an unpaid order via emergency manual non-cash channel and log an audit trail.
     */
    public function confirmFallbackNonCash(
        Order $order,
        string $fallbackChannel,
        string $cashierName,
        ?User $actorUser = null
    ): Order {
        $cashier = $this->normalizeCashierName($cashierName);
        $channel = trim($fallbackChannel);

        if ($channel === '') {
            throw ValidationException::withMessages([
                'fallback_channel' => 'Kanal Non-Tunai Cadangan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($order, $channel, $cashier, $actorUser): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                ! in_array($lockedOrder->status, [OrderStatus::MenungguBayar, OrderStatus::MenungguTunai], true)
                || $lockedOrder->queue_number !== null
            ) {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan belum dibayar yang dapat dialihkan ke Non-Tunai Cadangan.',
                ]);
            }

            $previousStatus = $lockedOrder->status->value;
            $paidAt = now()->toImmutable();

            $pendingPayment = $this->lockLatestPendingPayment($lockedOrder);
            $previousMethod = $pendingPayment?->method?->value;

            $this->persistPaidPayment($pendingPayment, $lockedOrder, [
                'method' => PaymentMethod::ManualNonCash,
                'fallback_channel' => $channel,
                'status' => PaymentStatus::Paid,
                'amount' => $lockedOrder->total_amount,
                'cash_received' => null,
                'change_amount' => null,
                'cashier_name_snapshot' => $cashier,
                'paid_at' => $paidAt,
            ]);

            $lockedOrder->forceFill([
                'cashier_name_snapshot' => $cashier,
            ])->save();

            $paidOrder = $this->queueNumberService->assignQueueNumber($lockedOrder, $paidAt);

            OrderAuditLog::create([
                'order_id' => $paidOrder->id,
                'action' => 'fallback_non_cash_confirmed',
                'actor_user_id' => $actorUser?->id,
                'cashier_name_snapshot' => $cashier,
                'reason' => "Pembayaran dikonfirmasi melalui Non-Tunai Cadangan ({$channel})",
                'metadata' => [
                    'previous_status' => $previousStatus,
                    'previous_payment_method' => $previousMethod,
                    'fallback_channel' => $channel,
                ],
            ]);

            return $paidOrder;
        }, 3);
    }

    /**
     * Create a manual counter order supporting Cash, Midtrans QRIS, and Manual Non-Cash.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createManualOrder(
        DiningTable $table,
        array $items,
        PaymentMethod $method,
        ?string $customerName,
        ?int $cashReceived,
        ?string $fallbackChannel,
        string $cashierName,
        User $cashierUser
    ): Order {
        $cashier = $this->normalizeCashierName($cashierName);

        if ($method === PaymentMethod::Cash) {
            if ($cashReceived === null || $cashReceived < 1) {
                throw ValidationException::withMessages([
                    'cash_received' => 'Nominal uang tunai diterima wajib diisi.',
                ]);
            }

            return DB::transaction(function () use (
                $table,
                $items,
                $customerName,
                $cashReceived,
                $cashier,
                $cashierUser
            ): Order {
                $order = $this->orderCreationService->createOrder(
                    $table,
                    $items,
                    PaymentMethod::Cash,
                    $customerName,
                    $cashierUser,
                    $cashier
                );

                return $this->confirmCashPayment($order, $cashReceived, $cashier);
            }, 3);
        }

        if ($method === PaymentMethod::ManualNonCash) {
            $channel = trim((string) $fallbackChannel);
            if ($channel === '') {
                throw ValidationException::withMessages([
                    'fallback_channel' => 'Kanal Non-Tunai Cadangan wajib diisi.',
                ]);
            }

            return DB::transaction(function () use (
                $table,
                $items,
                $customerName,
                $channel,
                $cashier,
                $cashierUser
            ): Order {
                $order = $this->orderCreationService->createOrder(
                    $table,
                    $items,
                    PaymentMethod::ManualNonCash,
                    $customerName,
                    $cashierUser,
                    $cashier
                );

                return $this->confirmFallbackNonCash($order, $channel, $cashier, $cashierUser);
            }, 3);
        }

        // Midtrans QRIS call happens inside OrderCreationService AFTER DB commit, never inside an open transaction.
        return $this->orderCreationService->createOrder(
            $table,
            $items,
            PaymentMethod::QrisMidtrans,
            $customerName,
            $cashierUser,
            $cashier
        );
    }

    private function normalizeCashierName(string $cashierName): string
    {
        $cashier = trim($cashierName);
        if ($cashier === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Isi Nama Kasir Jaga terlebih dahulu sebelum melakukan aksi operasional.',
            ]);
        }

        return $cashier;
    }

    private function lockLatestPendingPayment(Order $lockedOrder): ?Payment
    {
        return Payment::query()
            ->where('order_id', $lockedOrder->id)
            ->where('status', PaymentStatus::Pending)
            ->latest('id')
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  array{
     *     method: PaymentMethod,
     *     fallback_channel: ?string,
     *     status: PaymentStatus,
     *     amount: int,
     *     cash_received: ?int,
     *     change_amount: ?int,
     *     cashier_name_snapshot: string,
     *     paid_at: CarbonImmutable,
     * }  $attributes
     */
    private function persistPaidPayment(?Payment $pendingPayment, Order $lockedOrder, array $attributes): Payment
    {
        if ($pendingPayment) {
            $pendingPayment->forceFill($attributes)->save();

            return $pendingPayment;
        }

        return Payment::create(array_merge($attributes, [
            'order_id' => $lockedOrder->id,
        ]));
    }
}
