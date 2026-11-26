<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Services\SettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireUnpaidOrdersCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orders:expire-unpaid';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tandai pesanan belum dibayar yang melewati batas waktu sebagai kedaluwarsa.';

    /**
     * Execute the console command.
     */
    public function handle(SettingsService $settingsService): int
    {
        $expiryMinutes = max(1, (int) ($settingsService->allForStore()['unpaid_expiry_minutes'] ?? 15));
        $now = now();
        $cutoff = $now->copy()->subMinutes($expiryMinutes);

        $candidateIds = Order::query()
            ->whereIn('status', [OrderStatus::MenungguBayar, OrderStatus::MenungguTunai])
            ->whereNull('queue_number')
            ->where(function ($query) use ($cutoff, $now): void {
                $query->where('created_at', '<=', $cutoff)
                    ->orWhereHas('payments', function ($paymentQuery) use ($now): void {
                        $paymentQuery->where('status', PaymentStatus::Pending)
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', $now);
                    });
            })
            ->orderBy('id')
            ->pluck('id');

        $expiredCount = 0;

        foreach ($candidateIds as $orderId) {
            $wasExpired = DB::transaction(function () use ($orderId): bool {
                $lockedOrder = Order::query()
                    ->whereKey($orderId)
                    ->lockForUpdate()
                    ->first();

                if (! $lockedOrder) {
                    return false;
                }

                if (
                    ! in_array($lockedOrder->status, [OrderStatus::MenungguBayar, OrderStatus::MenungguTunai], true)
                    || $lockedOrder->queue_number !== null
                ) {
                    return false;
                }

                $lockedOrder->forceFill([
                    'status' => OrderStatus::Kedaluwarsa,
                    'queue_date' => null,
                    'queue_number' => null,
                ])->save();

                $pendingPayments = Payment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', PaymentStatus::Pending)
                    ->lockForUpdate()
                    ->get();

                foreach ($pendingPayments as $pendingPayment) {
                    $pendingPayment->forceFill([
                        'status' => PaymentStatus::Expired,
                    ])->save();
                }

                return true;
            }, 3);

            if ($wasExpired) {
                $expiredCount++;
            }
        }

        $this->info("{$expiredCount} pesanan belum dibayar ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
