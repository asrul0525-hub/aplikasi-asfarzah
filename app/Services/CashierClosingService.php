<?php

namespace App\Services;

use App\Enums\ExpenseSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Models\CashierClosing;
use App\Models\Expense;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierClosingService
{
    /**
     * Compute the non-mutating daily reconciliation preview for a single operational calendar date.
     *
     * @return array{
     *     closing_date: string,
     *     opening_cash: int,
     *     expected_cash_sales: int,
     *     expected_qris_midtrans_total: int,
     *     expected_manual_non_cash_total: int,
     *     total_gross_sales: int,
     *     paid_transaction_counts: array{cash: int, qris_midtrans: int, manual_non_cash: int},
     *     total_cash_drawer_refunds: int,
     *     total_owner_transfer_refunds: int,
     *     total_cash_drawer_expenses: int,
     *     expected_cash_total: int,
     *     active_orders_count: int,
     *     unpaid_orders_count: int,
     *     already_closed: bool,
     * }
     */
    public function previewClosing(CarbonInterface $date, int $openingCash = 0): array
    {
        if ($openingCash < 0) {
            throw ValidationException::withMessages([
                'opening_cash' => 'Modal awal laci tidak boleh bernilai negatif.',
            ]);
        }

        $target = $this->normalizeOperationalDate($date);
        $dateString = $target->toDateString();
        $startOfDay = $target->startOfDay();
        $endOfDay = $target->endOfDay();

        $paymentTotals = Payment::query()
            ->toBase()
            ->selectRaw('method, COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as tx_count')
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('paid_at', [$startOfDay, $endOfDay])
            ->groupBy('method')
            ->get()
            ->keyBy('method');

        $cashRow = $paymentTotals->get(PaymentMethod::Cash->value);
        $qrisRow = $paymentTotals->get(PaymentMethod::QrisMidtrans->value);
        $manualRow = $paymentTotals->get(PaymentMethod::ManualNonCash->value);

        $expectedCashSales = (int) ($cashRow->total_amount ?? 0);
        $expectedQrisTotal = (int) ($qrisRow->total_amount ?? 0);
        $expectedManualNonCashTotal = (int) ($manualRow->total_amount ?? 0);

        $refundTotals = OrderRefund::query()
            ->toBase()
            ->selectRaw('refund_method, COALESCE(SUM(refund_amount), 0) as total_amount')
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->groupBy('refund_method')
            ->pluck('total_amount', 'refund_method');

        $totalCashDrawerRefunds = (int) ($refundTotals->get(RefundMethod::CashDrawer->value) ?? 0);
        $totalOwnerTransferRefunds = (int) ($refundTotals->get(RefundMethod::OwnerTransfer->value) ?? 0);

        $totalCashDrawerExpenses = (int) Expense::query()
            ->where('source', ExpenseSource::CashierDrawer)
            ->whereDate('expense_date', $dateString)
            ->sum('amount');

        $totalGrossSales = $expectedCashSales + $expectedQrisTotal + $expectedManualNonCashTotal;
        $expectedCashTotal = $openingCash + $expectedCashSales - $totalCashDrawerRefunds - $totalCashDrawerExpenses;

        $activeOrdersCount = Order::query()
            ->whereIn('status', [OrderStatus::Dibayar, OrderStatus::DicetakDapur])
            ->count();

        $unpaidOrdersCount = Order::query()
            ->whereIn('status', [OrderStatus::MenungguBayar, OrderStatus::MenungguTunai])
            ->count();

        $alreadyClosed = CashierClosing::query()
            ->whereDate('closing_date', $dateString)
            ->exists();

        return [
            'closing_date' => $dateString,
            'opening_cash' => $openingCash,
            'expected_cash_sales' => $expectedCashSales,
            'expected_qris_midtrans_total' => $expectedQrisTotal,
            'expected_manual_non_cash_total' => $expectedManualNonCashTotal,
            'total_gross_sales' => $totalGrossSales,
            'paid_transaction_counts' => [
                'cash' => (int) ($cashRow->tx_count ?? 0),
                'qris_midtrans' => (int) ($qrisRow->tx_count ?? 0),
                'manual_non_cash' => (int) ($manualRow->tx_count ?? 0),
            ],
            'total_cash_drawer_refunds' => $totalCashDrawerRefunds,
            'total_owner_transfer_refunds' => $totalOwnerTransferRefunds,
            'total_cash_drawer_expenses' => $totalCashDrawerExpenses,
            'expected_cash_total' => $expectedCashTotal,
            'active_orders_count' => $activeOrdersCount,
            'unpaid_orders_count' => $unpaidOrdersCount,
            'already_closed' => $alreadyClosed,
        ];
    }

    /**
     * Persist the daily cashier closing record atomically (enforcing max 1 closing per date).
     */
    public function closeDay(
        CarbonInterface $date,
        int $actualCashCounted,
        string $cashierName,
        int $openingCash = 0,
        ?string $notes = null,
        ?User $user = null
    ): CashierClosing {
        $trimmedCashier = trim($cashierName);
        if ($trimmedCashier === '') {
            throw ValidationException::withMessages([
                'cashier_name' => 'Isi Nama Kasir Jaga terlebih dahulu sebelum melakukan tutup kasir.',
            ]);
        }

        if ($openingCash < 0) {
            throw ValidationException::withMessages([
                'opening_cash' => 'Modal awal laci tidak boleh bernilai negatif.',
            ]);
        }

        if ($actualCashCounted < 0) {
            throw ValidationException::withMessages([
                'actual_cash_counted' => 'Uang fisik yang dihitung tidak boleh bernilai negatif.',
            ]);
        }

        $trimmedNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $actor = $user
            ?? Auth::user()
            ?? User::query()
                ->where('is_active', true)
                ->orderByRaw("CASE WHEN role = 'cashier' THEN 0 ELSE 1 END")
                ->first();

        if (! $actor) {
            throw ValidationException::withMessages([
                'user' => 'Akun kasir tidak ditemukan untuk mencatat tutup kasir.',
            ]);
        }

        $target = $this->normalizeOperationalDate($date);
        $dateString = $target->toDateString();

        try {
            return DB::transaction(function () use (
                $target,
                $dateString,
                $actualCashCounted,
                $trimmedCashier,
                $openingCash,
                $trimmedNotes,
                $actor
            ): CashierClosing {
                $alreadyClosed = CashierClosing::query()
                    ->whereDate('closing_date', $dateString)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyClosed) {
                    throw ValidationException::withMessages([
                        'closing_date' => 'Tutup kasir untuk tanggal ini sudah tercatat (maksimal 1 kali per hari).',
                    ]);
                }

                $summary = $this->previewClosing($target, $openingCash);
                $differenceAmount = $actualCashCounted - $summary['expected_cash_total'];

                $closing = CashierClosing::create([
                    'closing_date' => $dateString,
                    'user_id' => $actor->id,
                    'cashier_name_snapshot' => $trimmedCashier,
                    'opening_cash' => $openingCash,
                    'expected_cash_sales' => $summary['expected_cash_sales'],
                    'expected_qris_midtrans_total' => $summary['expected_qris_midtrans_total'],
                    'expected_manual_non_cash_total' => $summary['expected_manual_non_cash_total'],
                    'total_cash_drawer_refunds' => $summary['total_cash_drawer_refunds'],
                    'total_cash_drawer_expenses' => $summary['total_cash_drawer_expenses'],
                    'expected_cash_total' => $summary['expected_cash_total'],
                    'actual_cash_counted' => $actualCashCounted,
                    'difference_amount' => $differenceAmount,
                    'notes' => $trimmedNotes,
                ]);

                OrderAuditLog::create([
                    'order_id' => null,
                    'action' => 'cashier_day_closed',
                    'actor_user_id' => $actor->id,
                    'cashier_name_snapshot' => $trimmedCashier,
                    'reason' => $trimmedNotes ?: "Tutup kasir harian {$dateString}",
                    'metadata' => [
                        'cashier_closing_id' => $closing->id,
                        'closing_date' => $dateString,
                        'opening_cash' => $openingCash,
                        'expected_cash_sales' => $summary['expected_cash_sales'],
                        'expected_qris_midtrans_total' => $summary['expected_qris_midtrans_total'],
                        'expected_manual_non_cash_total' => $summary['expected_manual_non_cash_total'],
                        'total_cash_drawer_refunds' => $summary['total_cash_drawer_refunds'],
                        'total_cash_drawer_expenses' => $summary['total_cash_drawer_expenses'],
                        'expected_cash_total' => $summary['expected_cash_total'],
                        'actual_cash_counted' => $actualCashCounted,
                        'difference_amount' => $differenceAmount,
                    ],
                ]);

                return $closing;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'closing_date' => 'Tutup kasir untuk tanggal ini sudah tercatat (maksimal 1 kali per hari).',
            ]);
        }
    }

    private function normalizeOperationalDate(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::instance($date)
            ->setTimezone((string) config('app.timezone', 'Asia/Jakarta'));
    }
}
