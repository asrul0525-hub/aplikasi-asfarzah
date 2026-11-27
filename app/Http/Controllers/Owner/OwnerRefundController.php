<?php

namespace App\Http\Controllers\Owner;

use App\Enums\OwnerTransferStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Enums\TableType;
use App\Http\Controllers\Controller;
use App\Models\OrderRefund;
use App\Models\OrderRefundItem;
use App\Services\OwnerReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OwnerRefundController extends Controller
{
    public function __construct(
        private readonly OwnerReportService $reportService,
    ) {}

    public function index(Request $request): Response
    {
        $range = $this->reportService->resolveDateRange(
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null,
            is_string($request->query('preset')) ? $request->query('preset') : null,
            7
        );

        $rawMethod = is_string($request->query('method')) ? $request->query('method') : 'all';
        $method = in_array($rawMethod, ['all', RefundMethod::OwnerTransfer->value, RefundMethod::CashDrawer->value], true)
            ? $rawMethod
            : 'all';

        $rawTransferStatus = is_string($request->query('transfer_status')) ? $request->query('transfer_status') : 'all';
        $transferStatus = in_array($rawTransferStatus, ['all', OwnerTransferStatus::Pending->value, OwnerTransferStatus::Transferred->value], true)
            ? $rawTransferStatus
            : 'all';

        $rangeStats = OrderRefund::query()
            ->toBase()
            ->selectRaw('refund_method, owner_transfer_status, COUNT(*) AS cnt, COALESCE(SUM(refund_amount), 0) AS total_amount')
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->groupBy('refund_method', 'owner_transfer_status')
            ->get();

        $pendingCount = 0;
        $pendingAmount = 0;
        $transferredCount = 0;
        $transferredAmount = 0;
        $cashDrawerCount = 0;
        $cashDrawerAmount = 0;

        foreach ($rangeStats as $stat) {
            if ($stat->refund_method === RefundMethod::OwnerTransfer->value) {
                if ($stat->owner_transfer_status === OwnerTransferStatus::Transferred->value) {
                    $transferredCount += (int) $stat->cnt;
                    $transferredAmount += (int) $stat->total_amount;
                } else {
                    $pendingCount += (int) $stat->cnt;
                    $pendingAmount += (int) $stat->total_amount;
                }
            } elseif ($stat->refund_method === RefundMethod::CashDrawer->value) {
                $cashDrawerCount += (int) $stat->cnt;
                $cashDrawerAmount += (int) $stat->total_amount;
            }
        }

        $globalPending = OrderRefund::query()
            ->toBase()
            ->selectRaw('COUNT(*) AS cnt, COALESCE(SUM(refund_amount), 0) AS total_amount')
            ->where('refund_method', RefundMethod::OwnerTransfer->value)
            ->where('owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->first();

        $refundsQuery = OrderRefund::query()
            ->with([
                'order.diningTable',
                'order.payments' => fn ($query) => $query->where('status', PaymentStatus::Paid)->orderByDesc('id'),
                'transferredBy:id,name',
                'items.orderItem',
            ])
            ->whereBetween('created_at', [$range['from'], $range['to']]);

        if ($method !== 'all') {
            $refundsQuery->where('refund_method', $method);
        }

        if ($transferStatus !== 'all') {
            $refundsQuery->where('refund_method', RefundMethod::OwnerTransfer)
                ->where('owner_transfer_status', $transferStatus);
        }

        $refunds = $refundsQuery
            ->orderByRaw("CASE WHEN refund_method = 'owner_transfer' AND owner_transfer_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (OrderRefund $refund): array => $this->serializeRefund($refund))
            ->values()
            ->all();

        return Inertia::render('Owner/Refunds', [
            'refunds' => $refunds,
            'summary' => [
                'pending_count' => $pendingCount,
                'pending_amount' => $pendingAmount,
                'global_pending_count' => (int) ($globalPending->cnt ?? 0),
                'global_pending_amount' => (int) ($globalPending->total_amount ?? 0),
                'transferred_count' => $transferredCount,
                'transferred_amount' => $transferredAmount,
                'cash_drawer_count' => $cashDrawerCount,
                'cash_drawer_amount' => $cashDrawerAmount,
                'total_amount' => $pendingAmount + $transferredAmount + $cashDrawerAmount,
            ],
            'filters' => [
                'from' => $range['from_str'],
                'to' => $range['to_str'],
                'preset' => $range['preset'],
                'method' => $method,
                'transfer_status' => $transferStatus,
            ],
        ]);
    }

    public function markTransferred(Request $request, OrderRefund $orderRefund): JsonResponse|RedirectResponse
    {
        $updated = $this->reportService->markOwnerTransferRefundPaid($orderRefund, $request->user());
        $updated->loadMissing([
            'order.payments' => fn ($query) => $query->where('status', PaymentStatus::Paid)->orderByDesc('id'),
        ]);

        $message = 'Refund transfer berhasil ditandai sudah ditransfer.';

        if ($request->expectsJson()) {
            return response()->json([
                'refund' => $this->serializeRefund($updated),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRefund(OrderRefund $refund): array
    {
        $order = $refund->order;
        $paidPayment = $order?->payments?->first();
        $paymentMethod = $paidPayment?->method instanceof PaymentMethod
            ? $paidPayment->method->value
            : ($paidPayment?->method ? (string) $paidPayment->method : null);

        $tableName = $order?->diningTable?->nama
            ?? ($order?->order_type === TableType::Takeaway ? 'Bungkus / Takeaway' : '-');

        $refundType = $refund->refund_type instanceof RefundType
            ? $refund->refund_type->value
            : (string) $refund->refund_type;

        $refundMethod = $refund->refund_method instanceof RefundMethod
            ? $refund->refund_method->value
            : (string) $refund->refund_method;

        $transferStatus = $refund->owner_transfer_status instanceof OwnerTransferStatus
            ? $refund->owner_transfer_status->value
            : ($refund->owner_transfer_status ? (string) $refund->owner_transfer_status : null);

        return [
            'id' => $refund->id,
            'order_id' => $refund->order_id,
            'order_code' => $order?->order_code,
            'queue_number' => $order?->queue_number,
            'table_name' => $tableName,
            'customer_name' => $order?->customer_name,
            'payment_method' => $paymentMethod,
            'fallback_channel' => $paidPayment?->fallback_channel,
            'refund_type' => $refundType,
            'refund_method' => $refundMethod,
            'refund_amount' => (int) $refund->refund_amount,
            'reason' => $refund->reason,
            'cashier_name_snapshot' => $refund->cashier_name_snapshot,
            'owner_transfer_status' => $transferStatus,
            'transferred_at' => $refund->transferred_at?->toIso8601String(),
            'transferred_by_user_id' => $refund->transferred_by_user_id,
            'transferred_by_name' => $refund->transferredBy?->name,
            'created_at' => $refund->created_at?->toIso8601String(),
            'items' => $refund->items
                ->sortBy('id')
                ->values()
                ->map(static fn (OrderRefundItem $item): array => [
                    'id' => $item->id,
                    'order_item_id' => $item->order_item_id,
                    'menu_name' => $item->orderItem?->menu_name_snapshot,
                    'cancelled_quantity' => (int) $item->cancelled_quantity,
                    'refund_amount' => (int) $item->refund_amount,
                ])
                ->all(),
        ];
    }
}
