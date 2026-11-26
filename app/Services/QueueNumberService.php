<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\DailyQueueCounter;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class QueueNumberService
{
    /**
     * Atomically assign a daily sequential queue number when an order transitions to paid.
     */
    public function assignQueueNumber(Order $order, ?CarbonInterface $paidAt = null): Order
    {
        return DB::transaction(function () use ($order, $paidAt): Order {
            // Lock orders before daily_queue_counters to maintain consistent lock order and prevent deadlocks.
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->queue_number !== null) {
                return $lockedOrder->load(['diningTable', 'items', 'latestPayment']);
            }

            if (
                $lockedOrder->status === OrderStatus::Kedaluwarsa
                || $lockedOrder->status === OrderStatus::Dibatalkan
            ) {
                throw new \DomainException('Nomor antrian tidak dapat diterbitkan untuk pesanan yang sudah kedaluwarsa atau dibatalkan.');
            }

            $timezone = config('app.timezone');
            $effectivePaidAt = $paidAt
                ? CarbonImmutable::instance($paidAt)->timezone($timezone)
                : now()->toImmutable()->timezone($timezone);
            $queueDate = $effectivePaidAt->toDateString();

            DB::table('daily_queue_counters')->insertOrIgnore([
                'queue_date' => $queueDate,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = DailyQueueCounter::query()
                ->whereKey($queueDate)
                ->lockForUpdate()
                ->firstOrFail();

            $nextNumber = $counter->last_number + 1;
            $counter->forceFill(['last_number' => $nextNumber])->save();

            $lockedOrder->forceFill([
                'status' => OrderStatus::Dibayar,
                'queue_date' => $queueDate,
                'queue_number' => $nextNumber,
                'paid_at' => $lockedOrder->paid_at ?? $effectivePaidAt,
            ])->save();

            return $lockedOrder->fresh(['diningTable', 'items', 'latestPayment']);
        }, 3);
    }

    /**
     * Format a queue number into a zero-padded display label (e.g. #001).
     */
    public static function formatQueueNumber(?int $queueNumber): ?string
    {
        if ($queueNumber === null) {
            return null;
        }

        return '#'.str_pad((string) $queueNumber, 3, '0', STR_PAD_LEFT);
    }
}
