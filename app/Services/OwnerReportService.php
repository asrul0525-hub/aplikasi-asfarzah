<?php

namespace App\Services;

use App\Enums\ExpenseSource;
use App\Enums\OrderStatus;
use App\Enums\OwnerTransferStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\CashierClosing;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerReportService
{
    private const MONTH_ABBR_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    /**
     * Resolve query-string date filters and presets into non-mutating Jakarta calendar bounds.
     *
     * @return array{
     *     from: CarbonImmutable,
     *     to: CarbonImmutable,
     *     from_str: string,
     *     to_str: string,
     *     preset: string,
     * }
     */
    public function resolveDateRange(
        ?string $from = null,
        ?string $to = null,
        ?string $preset = null,
        int $defaultDays = 7
    ): array {
        $timezone = $this->timezone();
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $normalizedPreset = is_string($preset) ? trim($preset) : '';

        if ($normalizedPreset === 'today') {
            $start = $today;
            $end = $today;
            $resolvedPreset = 'today';
        } elseif ($normalizedPreset === '7days') {
            $start = $today->subDays(6);
            $end = $today;
            $resolvedPreset = '7days';
        } elseif ($normalizedPreset === 'month') {
            $start = $today->startOfMonth();
            $end = $today;
            $resolvedPreset = 'month';
        } else {
            $parsedFrom = $this->parseDateString($from, $timezone);
            $parsedTo = $this->parseDateString($to, $timezone);

            if ($parsedFrom !== null && $parsedTo !== null) {
                $start = $parsedFrom;
                $end = $parsedTo;
                if ($start->gt($end)) {
                    [$start, $end] = [$end, $start];
                }
            } elseif ($parsedFrom !== null) {
                $start = $parsedFrom;
                $end = $today;
                if ($start->gt($end)) {
                    [$start, $end] = [$end, $start];
                }
            } elseif ($parsedTo !== null) {
                $end = $parsedTo;
                $start = $end->subDays(max(0, $defaultDays - 1));
            } else {
                $start = $today->subDays(max(0, $defaultDays - 1));
                $end = $today;
            }

            if ($normalizedPreset === 'custom') {
                $resolvedPreset = 'custom';
            } elseif ($start->equalTo($today) && $end->equalTo($today)) {
                $resolvedPreset = 'today';
            } elseif ($start->equalTo($today->subDays(6)) && $end->equalTo($today)) {
                $resolvedPreset = '7days';
            } elseif ($start->equalTo($today->startOfMonth()) && $end->equalTo($today)) {
                $resolvedPreset = 'month';
            } else {
                $resolvedPreset = 'custom';
            }
        }

        return [
            'from' => $start->startOfDay(),
            'to' => $end->endOfDay(),
            'from_str' => $start->toDateString(),
            'to_str' => $end->toDateString(),
            'preset' => $resolvedPreset,
        ];
    }

    /**
     * Compute the unified owner financial, operational, delivery, and closing summary for a date range.
     *
     * @return array<string, mixed>
     */
    public function getSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $range = $this->normalizeRange($from, $to);
        $rangeStart = $range['range_start'];
        $rangeEnd = $range['range_end'];
        $fromStr = $range['from_str'];
        $toStr = $range['to_str'];
        $timezone = $range['timezone'];

        // 1. Gross payments grouped by payment method
        $paymentRows = Payment::query()
            ->toBase()
            ->selectRaw('method, COALESCE(SUM(amount), 0) AS total_amount, COUNT(*) AS tx_count')
            ->where('status', PaymentStatus::Paid->value)
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->groupBy('method')
            ->get()
            ->keyBy('method');

        $cashRevenue = (int) ($paymentRows->get(PaymentMethod::Cash->value)->total_amount ?? 0);
        $qrisRevenue = (int) ($paymentRows->get(PaymentMethod::QrisMidtrans->value)->total_amount ?? 0);
        $manualNonCashRevenue = (int) ($paymentRows->get(PaymentMethod::ManualNonCash->value)->total_amount ?? 0);
        $grossRevenue = $cashRevenue + $qrisRevenue + $manualNonCashRevenue;

        $totalTransactions = (int) ($paymentRows->get(PaymentMethod::Cash->value)->tx_count ?? 0)
            + (int) ($paymentRows->get(PaymentMethod::QrisMidtrans->value)->tx_count ?? 0)
            + (int) ($paymentRows->get(PaymentMethod::ManualNonCash->value)->tx_count ?? 0);

        // 2. Refunds grouped by refund_method + pending transfer counts
        $refundRows = OrderRefund::query()
            ->toBase()
            ->selectRaw('refund_method, COALESCE(SUM(refund_amount), 0) AS total_amount, COUNT(*) AS refund_count')
            ->whereBetween('created_at', [$rangeStart, $rangeEnd])
            ->groupBy('refund_method')
            ->get()
            ->keyBy('refund_method');

        $cashDrawerRefunds = (int) ($refundRows->get(RefundMethod::CashDrawer->value)->total_amount ?? 0);
        $ownerTransferRefunds = (int) ($refundRows->get(RefundMethod::OwnerTransfer->value)->total_amount ?? 0);
        $totalRefunds = $cashDrawerRefunds + $ownerTransferRefunds;
        $refundsCount = (int) ($refundRows->get(RefundMethod::CashDrawer->value)->refund_count ?? 0)
            + (int) ($refundRows->get(RefundMethod::OwnerTransfer->value)->refund_count ?? 0);

        $pendingInRange = OrderRefund::query()
            ->toBase()
            ->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(refund_amount), 0) AS total_amount')
            ->where('refund_method', RefundMethod::OwnerTransfer->value)
            ->where('owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->whereBetween('created_at', [$rangeStart, $rangeEnd])
            ->first();

        $pendingGlobal = OrderRefund::query()
            ->toBase()
            ->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(refund_amount), 0) AS total_amount')
            ->where('refund_method', RefundMethod::OwnerTransfer->value)
            ->where('owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->first();

        // Non-fanout attribution of refunds to the order's latest paid payment method
        $latestPaidSub = DB::table('payments')
            ->selectRaw('order_id, MAX(id) AS latest_paid_id')
            ->where('status', PaymentStatus::Paid->value)
            ->groupBy('order_id');

        $latestMethodSub = DB::table('payments AS p')
            ->joinSub($latestPaidSub, 'max_p', static function ($join): void {
                $join->on('max_p.latest_paid_id', '=', 'p.id');
            })
            ->select('p.order_id', 'p.method');

        $refundedByMethod = DB::table('order_refunds AS r')
            ->joinSub($latestMethodSub, 'lp', static function ($join): void {
                $join->on('lp.order_id', '=', 'r.order_id');
            })
            ->selectRaw('lp.method, COALESCE(SUM(r.refund_amount), 0) AS total_refunded')
            ->whereBetween('r.created_at', [$rangeStart, $rangeEnd])
            ->groupBy('lp.method')
            ->pluck('total_refunded', 'method');

        $methodDefinitions = [
            PaymentMethod::Cash->value => 'Tunai',
            PaymentMethod::QrisMidtrans->value => 'QRIS Midtrans',
            PaymentMethod::ManualNonCash->value => 'Non-Tunai Cadangan',
        ];

        $revenueByMethod = [];
        foreach ($methodDefinitions as $methodKey => $methodLabel) {
            $grossForMethod = (int) ($paymentRows->get($methodKey)->total_amount ?? 0);
            $txForMethod = (int) ($paymentRows->get($methodKey)->tx_count ?? 0);
            $refundedForMethod = (int) ($refundedByMethod->get($methodKey) ?? 0);

            $revenueByMethod[] = [
                'method' => $methodKey,
                'label' => $methodLabel,
                'transactions' => $txForMethod,
                'gross' => $grossForMethod,
                'refunded' => $refundedForMethod,
                'net' => $grossForMethod - $refundedForMethod,
            ];
        }

        // 3. Net revenue, unified expenses (cashier_drawer + owner_direct), and cashflow P&L
        $netRevenue = $grossRevenue - $totalRefunds;

        $expenseRows = Expense::query()
            ->toBase()
            ->selectRaw('source, COALESCE(SUM(amount), 0) AS total_amount')
            ->whereBetween('expense_date', [$fromStr, $toStr])
            ->groupBy('source')
            ->pluck('total_amount', 'source');

        $cashierDrawerExpenses = (int) ($expenseRows->get(ExpenseSource::CashierDrawer->value) ?? 0);
        $ownerDirectExpenses = (int) ($expenseRows->get(ExpenseSource::OwnerDirect->value) ?? 0);
        $totalExpenses = $cashierDrawerExpenses + $ownerDirectExpenses;
        $estimatedProfit = $netRevenue - $totalExpenses;

        // 4. Delivery & SLA metrics
        $storeSettings = $this->settingsService->allForStore();
        $warningRedMinutes = (int) ($storeSettings['warning_red_minutes'] ?? 25);
        $redSeconds = max(60, $warningRedMinutes * 60);

        $completedOrdersCount = Order::query()
            ->where('status', OrderStatus::SelesaiDiantar)
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->count();

        $deliveryStats = Order::query()
            ->toBase()
            ->selectRaw('COUNT(*) AS cnt, AVG(GREATEST(0, TIMESTAMPDIFF(SECOND, paid_at, served_at))) AS avg_sec')
            ->where('status', OrderStatus::SelesaiDiantar->value)
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->whereNotNull('paid_at')
            ->whereNotNull('served_at')
            ->first();

        $averageDeliveryMinutes = ((int) ($deliveryStats->cnt ?? 0)) > 0
            ? round(((float) $deliveryStats->avg_sec) / 60, 1)
            : null;

        $lateOrdersCount = Order::query()
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->whereIn('status', [
                OrderStatus::Dibayar,
                OrderStatus::DicetakDapur,
                OrderStatus::SelesaiDiantar,
            ])
            ->where(function ($query) use ($redSeconds): void {
                $query->whereNotNull('customer_delayed_flag_at')
                    ->orWhere(function ($inner) use ($redSeconds): void {
                        $inner->whereNotNull('served_at')
                            ->whereRaw('TIMESTAMPDIFF(SECOND, paid_at, served_at) >= ?', [$redSeconds]);
                    });
            })
            ->count();

        // 5. Top menus (up to 10)
        $topMenus = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->selectRaw('order_items.menu_name_snapshot AS menu_name')
            ->selectRaw('SUM(GREATEST(0, CAST(order_items.quantity AS SIGNED) - CAST(order_items.cancelled_quantity AS SIGNED))) AS total_qty')
            ->selectRaw('SUM(GREATEST(0, CAST(order_items.quantity AS SIGNED) - CAST(order_items.cancelled_quantity AS SIGNED)) * order_items.unit_price_snapshot) AS total_revenue')
            ->whereBetween('orders.paid_at', [$rangeStart, $rangeEnd])
            ->whereIn('orders.status', [
                OrderStatus::Dibayar->value,
                OrderStatus::DicetakDapur->value,
                OrderStatus::SelesaiDiantar->value,
            ])
            ->groupBy('order_items.menu_name_snapshot')
            ->havingRaw('SUM(GREATEST(0, CAST(order_items.quantity AS SIGNED) - CAST(order_items.cancelled_quantity AS SIGNED))) > 0')
            ->orderByDesc('total_qty')
            ->orderByDesc('total_revenue')
            ->limit(10)
            ->get()
            ->map(static fn (object $row): array => [
                'menu_name' => (string) $row->menu_name,
                'total_qty' => (int) $row->total_qty,
                'total_revenue' => (int) $row->total_revenue,
            ])
            ->values()
            ->all();

        // 6. Daily cashflow series (computed in Jakarta timezone in PHP to avoid MySQL TZ table dependency)
        $dailySeries = $this->buildDailySeries($rangeStart, $rangeEnd, $fromStr, $toStr, $timezone);

        // 7. Cashier closings in range
        $closings = CashierClosing::query()
            ->with('user:id,name')
            ->whereBetween('closing_date', [$fromStr, $toStr])
            ->orderByDesc('closing_date')
            ->get()
            ->map(static fn (CashierClosing $closing): array => [
                'id' => $closing->id,
                'closing_date' => $closing->closing_date?->toDateString(),
                'cashier_name_snapshot' => $closing->cashier_name_snapshot,
                'user_name' => $closing->user?->name,
                'opening_cash' => (int) $closing->opening_cash,
                'expected_cash_sales' => (int) $closing->expected_cash_sales,
                'expected_qris_midtrans_total' => (int) $closing->expected_qris_midtrans_total,
                'expected_manual_non_cash_total' => (int) $closing->expected_manual_non_cash_total,
                'total_cash_drawer_refunds' => (int) $closing->total_cash_drawer_refunds,
                'total_cash_drawer_expenses' => (int) $closing->total_cash_drawer_expenses,
                'expected_cash_total' => (int) $closing->expected_cash_total,
                'actual_cash_counted' => (int) $closing->actual_cash_counted,
                'difference_amount' => (int) $closing->difference_amount,
                'notes' => $closing->notes,
                'created_at' => $closing->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'from' => $fromStr,
            'to' => $toStr,
            'days_count' => (int) $rangeStart->startOfDay()->diffInDays($rangeEnd->startOfDay()) + 1,
            'gross_revenue' => $grossRevenue,
            'total_transactions' => $totalTransactions,
            'cash_revenue' => $cashRevenue,
            'qris_revenue' => $qrisRevenue,
            'manual_non_cash_revenue' => $manualNonCashRevenue,
            'cash_drawer_refunds' => $cashDrawerRefunds,
            'owner_transfer_refunds' => $ownerTransferRefunds,
            'total_refunds' => $totalRefunds,
            'refunds_count' => $refundsCount,
            'owner_transfer_pending_count' => (int) ($pendingInRange->cnt ?? 0),
            'owner_transfer_pending_amount' => (int) ($pendingInRange->total_amount ?? 0),
            'global_owner_transfer_pending_count' => (int) ($pendingGlobal->cnt ?? 0),
            'global_owner_transfer_pending_amount' => (int) ($pendingGlobal->total_amount ?? 0),
            'net_revenue' => $netRevenue,
            'cashier_drawer_expenses' => $cashierDrawerExpenses,
            'owner_direct_expenses' => $ownerDirectExpenses,
            'total_expenses' => $totalExpenses,
            'estimated_profit' => $estimatedProfit,
            'revenue_by_method' => $revenueByMethod,
            'completed_orders_count' => $completedOrdersCount,
            'average_delivery_minutes' => $averageDeliveryMinutes,
            'late_orders_count' => $lateOrdersCount,
            'warning_red_minutes' => $warningRedMinutes,
            'top_menus' => $topMenus,
            'daily_series' => $dailySeries,
            'closings' => $closings,
        ];
    }

    /**
     * Confirm an owner-transfer refund as transferred and write an immutable audit log.
     */
    public function markOwnerTransferRefundPaid(OrderRefund $refund, User $owner): OrderRefund
    {
        if (! $owner->hasActiveRole(UserRole::Owner)) {
            throw ValidationException::withMessages([
                'owner' => 'Hanya akun Owner aktif yang dapat mengonfirmasi transfer refund.',
            ]);
        }

        return DB::transaction(function () use ($refund, $owner): OrderRefund {
            $locked = OrderRefund::query()
                ->whereKey($refund->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->refund_method !== RefundMethod::OwnerTransfer) {
                throw ValidationException::withMessages([
                    'refund' => 'Hanya refund dengan metode Transfer Manual Owner yang perlu konfirmasi transfer.',
                ]);
            }

            if ($locked->owner_transfer_status === OwnerTransferStatus::Transferred) {
                throw ValidationException::withMessages([
                    'refund' => 'Refund transfer ini sudah ditandai lunas ditransfer.',
                ]);
            }

            $locked->owner_transfer_status = OwnerTransferStatus::Transferred;
            $locked->transferred_at = now()->toImmutable();
            $locked->transferred_by_user_id = $owner->id;
            $locked->save();

            OrderAuditLog::create([
                'order_id' => $locked->order_id,
                'action' => 'owner_transfer_refund_paid',
                'actor_user_id' => $owner->id,
                'cashier_name_snapshot' => $locked->cashier_name_snapshot,
                'reason' => "Owner menandai refund transfer #{$locked->id} telah ditransfer",
                'metadata' => [
                    'order_refund_id' => $locked->id,
                    'refund_amount' => (int) $locked->refund_amount,
                ],
            ]);

            return $locked->fresh(['order.diningTable', 'transferredBy', 'items.orderItem']);
        }, 3);
    }

    /**
     * Record a direct owner expense (source = owner_direct) with optional receipt upload.
     */
    public function recordOwnerExpense(
        int $categoryId,
        int $amount,
        string $description,
        CarbonInterface $date,
        User $owner,
        ?UploadedFile $receipt = null
    ): Expense {
        if (! $owner->hasActiveRole(UserRole::Owner)) {
            throw ValidationException::withMessages([
                'owner' => 'Hanya akun Owner aktif yang dapat mencatat pengeluaran Owner.',
            ]);
        }

        $trimmedDescription = trim($description);
        if ($trimmedDescription === '') {
            throw ValidationException::withMessages([
                'description' => 'Keterangan pengeluaran wajib diisi.',
            ]);
        }

        if ($amount < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pengeluaran minimal Rp 1.',
            ]);
        }

        $category = ExpenseCategory::query()
            ->whereKey($categoryId)
            ->where('is_active', true)
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Kategori pengeluaran tidak ditemukan atau sedang non-aktif.',
            ]);
        }

        $targetDate = CarbonImmutable::instance($date)
            ->setTimezone($this->timezone())
            ->toDateString();

        $receiptPath = null;
        if ($receipt !== null) {
            $storedPath = $receipt->store('expense-receipts', 'public');
            if (! is_string($storedPath) || $storedPath === '') {
                throw ValidationException::withMessages([
                    'receipt_image' => 'Gagal menyimpan file lampiran nota.',
                ]);
            }
            $receiptPath = $storedPath;
        }

        try {
            $expense = Expense::create([
                'expense_date' => $targetDate,
                'expense_category_id' => $category->id,
                'source' => ExpenseSource::OwnerDirect,
                'description' => $trimmedDescription,
                'amount' => $amount,
                'receipt_image_path' => $receiptPath,
                'cashier_name_snapshot' => null,
                'created_by_user_id' => $owner->id,
            ]);
        } catch (\Throwable $exception) {
            if (is_string($receiptPath) && $receiptPath !== '') {
                Storage::disk('public')->delete($receiptPath);
            }

            throw $exception;
        }

        return $expense->load(['category', 'createdBy']);
    }

    /**
     * Stream an Excel-compatible UTF-8 BOM CSV export with formula-injection neutralization.
     */
    public function exportCsv(string $type, CarbonInterface $from, CarbonInterface $to): StreamedResponse
    {
        if (! in_array($type, ['income', 'expenses', 'refunds', 'closings'], true)) {
            throw ValidationException::withMessages([
                'type' => 'Jenis ekspor CSV tidak valid.',
            ]);
        }

        $range = $this->normalizeRange($from, $to);
        $rangeStart = $range['range_start'];
        $rangeEnd = $range['range_end'];
        $fromStr = $range['from_str'];
        $toStr = $range['to_str'];
        $timezone = $range['timezone'];

        $filename = "asfarzah-{$type}-{$fromStr}-sd-{$toStr}.csv";

        return response()->streamDownload(function () use ($type, $rangeStart, $rangeEnd, $fromStr, $toStr, $timezone): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for Indonesian Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            match ($type) {
                'income' => $this->writeIncomeCsv($handle, $rangeStart, $rangeEnd, $timezone),
                'expenses' => $this->writeExpensesCsv($handle, $fromStr, $toStr),
                'refunds' => $this->writeRefundsCsv($handle, $rangeStart, $rangeEnd, $timezone),
                'closings' => $this->writeClosingsCsv($handle, $fromStr, $toStr),
            };

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @return array{
     *     timezone: string,
     *     range_start: CarbonImmutable,
     *     range_end: CarbonImmutable,
     *     from_str: string,
     *     to_str: string,
     * }
     */
    private function normalizeRange(CarbonInterface $from, CarbonInterface $to): array
    {
        $timezone = $this->timezone();
        $start = CarbonImmutable::instance($from)->setTimezone($timezone);
        $end = CarbonImmutable::instance($to)->setTimezone($timezone);

        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $rangeStart = $start->startOfDay();
        $rangeEnd = $end->endOfDay();

        return [
            'timezone' => $timezone,
            'range_start' => $rangeStart,
            'range_end' => $rangeEnd,
            'from_str' => $rangeStart->toDateString(),
            'to_str' => $rangeEnd->toDateString(),
        ];
    }

    /**
     * @return array<int, array{date: string, label: string, gross_revenue: int, refunds: int, net_revenue: int, expenses: int, estimated_profit: int}>
     */
    private function buildDailySeries(
        CarbonImmutable $rangeStart,
        CarbonImmutable $rangeEnd,
        string $fromStr,
        string $toStr,
        string $timezone
    ): array {
        $grossByDate = [];
        Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->get(['amount', 'paid_at'])
            ->each(function (Payment $payment) use (&$grossByDate, $timezone): void {
                if (! $payment->paid_at) {
                    return;
                }
                $dateKey = $payment->paid_at->copy()->setTimezone($timezone)->toDateString();
                $grossByDate[$dateKey] = ($grossByDate[$dateKey] ?? 0) + (int) $payment->amount;
            });

        $refundsByDate = [];
        OrderRefund::query()
            ->whereBetween('created_at', [$rangeStart, $rangeEnd])
            ->get(['refund_amount', 'created_at'])
            ->each(function (OrderRefund $refund) use (&$refundsByDate, $timezone): void {
                if (! $refund->created_at) {
                    return;
                }
                $dateKey = $refund->created_at->copy()->setTimezone($timezone)->toDateString();
                $refundsByDate[$dateKey] = ($refundsByDate[$dateKey] ?? 0) + (int) $refund->refund_amount;
            });

        $expensesByDate = [];
        Expense::query()
            ->toBase()
            ->selectRaw('expense_date, COALESCE(SUM(amount), 0) AS total_amount')
            ->whereBetween('expense_date', [$fromStr, $toStr])
            ->groupBy('expense_date')
            ->get()
            ->each(function (object $row) use (&$expensesByDate): void {
                $expensesByDate[(string) $row->expense_date] = (int) $row->total_amount;
            });

        $daysCount = (int) $rangeStart->startOfDay()->diffInDays($rangeEnd->startOfDay()) + 1;

        if ($daysCount <= 62) {
            $dates = [];
            $cursor = $rangeStart->startOfDay();
            $last = $rangeEnd->startOfDay();
            while ($cursor->lte($last)) {
                $dates[] = $cursor->toDateString();
                $cursor = $cursor->addDay();
            }
        } else {
            $dates = array_values(array_unique(array_merge(
                array_keys($grossByDate),
                array_keys($refundsByDate),
                array_keys($expensesByDate)
            )));
            sort($dates);
        }

        $series = [];
        foreach ($dates as $dateKey) {
            $gross = (int) ($grossByDate[$dateKey] ?? 0);
            $refunds = (int) ($refundsByDate[$dateKey] ?? 0);
            $net = $gross - $refunds;
            $expenses = (int) ($expensesByDate[$dateKey] ?? 0);

            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $dateKey, $timezone);
            $monthAbbr = $parsed ? (self::MONTH_ABBR_ID[$parsed->month] ?? $parsed->format('M')) : '';
            $label = $parsed ? "{$parsed->format('d')} {$monthAbbr}" : $dateKey;

            $series[] = [
                'date' => $dateKey,
                'label' => $label,
                'gross_revenue' => $gross,
                'refunds' => $refunds,
                'net_revenue' => $net,
                'expenses' => $expenses,
                'estimated_profit' => $net - $expenses,
            ];
        }

        return $series;
    }

    /**
     * @param  resource  $handle
     */
    private function writeIncomeCsv($handle, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, string $timezone): void
    {
        $this->writeCsvRow($handle, [
            'No Antrian',
            'Kode Order',
            'Tipe Lokasi',
            'Nama Pelanggan',
            'Metode Bayar',
            'Kanal Fallback',
            'Waktu Lunas (WIB)',
            'Status Order',
            'Nominal Kotor (Rp)',
            'Refund (Rp)',
            'Omzet Bersih (Rp)',
            'Kasir Jaga',
        ]);

        Order::query()
            ->with([
                'diningTable',
                'payments' => fn ($query) => $query->where('status', PaymentStatus::Paid)->orderByDesc('id'),
            ])
            ->whereNotNull('paid_at')
            ->whereBetween('paid_at', [$rangeStart, $rangeEnd])
            ->whereIn('status', [
                OrderStatus::Dibayar,
                OrderStatus::DicetakDapur,
                OrderStatus::SelesaiDiantar,
                OrderStatus::Dibatalkan,
            ])
            ->orderBy('paid_at')
            ->orderBy('id')
            ->chunk(200, function ($orders) use ($handle, $timezone): void {
                foreach ($orders as $order) {
                    /** @var Order $order */
                    $paidPayment = $order->payments->first();
                    $locationLabel = $order->diningTable?->nama
                        ?? ($order->order_type === TableType::Takeaway ? 'Takeaway' : 'Dine-In');

                    $gross = (int) $order->total_amount;
                    $refunded = (int) $order->refunded_amount;
                    $net = max(0, $gross - $refunded);

                    $this->writeCsvRow($handle, [
                        QueueNumberService::formatQueueNumber($order->queue_number) ?? '-',
                        $order->order_code,
                        $locationLabel,
                        $order->customer_name ?? '-',
                        $this->formatPaymentMethodLabel($paidPayment?->method),
                        $paidPayment?->fallback_channel ?? '-',
                        $order->paid_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s') ?? '-',
                        $this->formatOrderStatusLabel($order->status),
                        $gross,
                        $refunded,
                        $net,
                        $order->cashier_name_snapshot ?? $paidPayment?->cashier_name_snapshot ?? '-',
                    ]);
                }
            });
    }

    /**
     * @param  resource  $handle
     */
    private function writeExpensesCsv($handle, string $fromStr, string $toStr): void
    {
        $this->writeCsvRow($handle, [
            'Tanggal',
            'Sumber',
            'Kategori',
            'Keterangan',
            'Nominal (Rp)',
            'Kasir / Pencatat',
            'Lampiran Nota',
        ]);

        Expense::query()
            ->with(['category', 'createdBy'])
            ->whereBetween('expense_date', [$fromStr, $toStr])
            ->orderBy('expense_date')
            ->orderBy('id')
            ->chunk(200, function ($expenses) use ($handle): void {
                foreach ($expenses as $expense) {
                    /** @var Expense $expense */
                    $isDrawer = $expense->source === ExpenseSource::CashierDrawer;
                    $recorder = $isDrawer
                        ? ($expense->cashier_name_snapshot ?? '-')
                        : ($expense->createdBy?->name ?? 'Owner');

                    $this->writeCsvRow($handle, [
                        $expense->expense_date?->toDateString() ?? '-',
                        $isDrawer ? 'Laci Kasir' : 'Langsung Owner',
                        $expense->category?->name ?? '-',
                        $expense->description,
                        (int) $expense->amount,
                        $recorder,
                        $expense->receipt_image_path ? 'Ada' : 'Tidak ada',
                    ]);
                }
            });
    }

    /**
     * @param  resource  $handle
     */
    private function writeRefundsCsv($handle, CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd, string $timezone): void
    {
        $this->writeCsvRow($handle, [
            'Waktu Refund (WIB)',
            'Kode Order',
            'Tipe',
            'Metode Refund',
            'Nominal Refund (Rp)',
            'Alasan',
            'Status Transfer Owner',
            'Waktu Transfer (WIB)',
            'Kasir Jaga',
        ]);

        OrderRefund::query()
            ->with('order:id,order_code')
            ->whereBetween('created_at', [$rangeStart, $rangeEnd])
            ->orderBy('created_at')
            ->orderBy('id')
            ->chunk(200, function ($refunds) use ($handle, $timezone): void {
                foreach ($refunds as $refund) {
                    /** @var OrderRefund $refund */
                    $isOwnerTransfer = $refund->refund_method === RefundMethod::OwnerTransfer;
                    $transferStatusLabel = '-';
                    if ($isOwnerTransfer) {
                        $transferStatusLabel = $refund->owner_transfer_status === OwnerTransferStatus::Transferred
                            ? 'Sudah Ditransfer'
                            : 'Menunggu Transfer';
                    }

                    $this->writeCsvRow($handle, [
                        $refund->created_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s') ?? '-',
                        $refund->order?->order_code ?? '-',
                        $refund->refund_type === RefundType::Full ? 'Penuh' : 'Parsial',
                        $isOwnerTransfer ? 'Transfer Manual Owner' : 'Tunai Laci Kasir',
                        (int) $refund->refund_amount,
                        $refund->reason,
                        $transferStatusLabel,
                        $refund->transferred_at?->copy()->setTimezone($timezone)->format('Y-m-d H:i:s') ?? '-',
                        $refund->cashier_name_snapshot,
                    ]);
                }
            });
    }

    /**
     * @param  resource  $handle
     */
    private function writeClosingsCsv($handle, string $fromStr, string $toStr): void
    {
        $this->writeCsvRow($handle, [
            'Tanggal Tutup Kasir',
            'Kasir Jaga',
            'Modal Awal (Rp)',
            'Penjualan Tunai (Rp)',
            'Penjualan QRIS Midtrans (Rp)',
            'Penjualan Non-Tunai Cadangan (Rp)',
            'Refund Tunai Laci (Rp)',
            'Kas Keluar Laci (Rp)',
            'Tunai Seharusnya (Rp)',
            'Uang Fisik Dihitung (Rp)',
            'Selisih (Rp)',
            'Catatan',
        ]);

        CashierClosing::query()
            ->whereBetween('closing_date', [$fromStr, $toStr])
            ->orderBy('closing_date')
            ->orderBy('id')
            ->chunk(200, function ($closings) use ($handle): void {
                foreach ($closings as $closing) {
                    /** @var CashierClosing $closing */
                    $this->writeCsvRow($handle, [
                        $closing->closing_date?->toDateString() ?? '-',
                        $closing->cashier_name_snapshot,
                        (int) $closing->opening_cash,
                        (int) $closing->expected_cash_sales,
                        (int) $closing->expected_qris_midtrans_total,
                        (int) $closing->expected_manual_non_cash_total,
                        (int) $closing->total_cash_drawer_refunds,
                        (int) $closing->total_cash_drawer_expenses,
                        (int) $closing->expected_cash_total,
                        (int) $closing->actual_cash_counted,
                        (int) $closing->difference_amount,
                        $closing->notes ?? '-',
                    ]);
                }
            });
    }

    /**
     * @param  resource  $handle
     * @param  array<int, mixed>  $cells
     */
    private function writeCsvRow($handle, array $cells): void
    {
        $sanitized = array_map($this->csvSafeCell(...), $cells);
        fputcsv($handle, $sanitized, ',', '"', '');
    }

    private function csvSafeCell(mixed $value): string|int
    {
        if (is_int($value)) {
            return $value;
        }

        if ($value === null) {
            return '';
        }

        $text = (string) $value;
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    private function formatPaymentMethodLabel(?PaymentMethod $method): string
    {
        return match ($method) {
            PaymentMethod::Cash => 'Tunai',
            PaymentMethod::QrisMidtrans => 'QRIS Midtrans',
            PaymentMethod::ManualNonCash => 'Non-Tunai Cadangan',
            default => '-',
        };
    }

    private function formatOrderStatusLabel(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Dibayar => 'Dibayar',
            OrderStatus::DicetakDapur => 'Dicetak Dapur',
            OrderStatus::SelesaiDiantar => 'Selesai Diantar',
            OrderStatus::Dibatalkan => 'Dibatalkan',
            OrderStatus::MenungguBayar => 'Menunggu Bayar',
            OrderStatus::MenungguTunai => 'Menunggu Tunai',
            OrderStatus::Kedaluwarsa => 'Kedaluwarsa',
        };
    }

    private function parseDateString(?string $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $trimmed, $timezone);
        if (! $parsed || $parsed->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $parsed;
    }

    private function timezone(): string
    {
        return (string) config('app.timezone', 'Asia/Jakarta');
    }
}
