<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\StoreOrderRefundRequest;
use App\Models\Order;
use App\Models\OrderRefundItem;
use App\Services\CashierDutyService;
use App\Services\OrderRefundService;
use App\Services\QueueNumberService;
use App\Services\ThermalReceiptFormatter;
use Illuminate\Http\JsonResponse;

class CashierRefundController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService,
        private readonly OrderRefundService $orderRefundService,
        private readonly ThermalReceiptFormatter $formatter
    ) {}

    public function store(StoreOrderRefundRequest $request, Order $order): JsonResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $validated = $request->validated();

        $refund = $this->orderRefundService->refundOrder(
            $order,
            $validated['items'],
            RefundMethod::from((string) $validated['refund_method']),
            (string) $validated['reason'],
            $cashierName,
            $request->user()
        );

        $kitchenCorrection = null;
        if ($refund->requiresKitchenCorrection) {
            $payload = $this->formatter->formatCancellationCorrection($refund->order, $refund);
            $kitchenCorrection = [
                'ticket_type' => 'cancellation_correction',
                'escpos_payload' => $payload,
                'escpos_base64' => base64_encode($payload),
                'preview_text' => ThermalReceiptFormatter::stripEscPos($payload),
            ];
        }

        $queueLabel = QueueNumberService::formatQueueNumber($refund->order->queue_number)
            ?? $refund->order->order_code;
        $isFull = $refund->refund_type === RefundType::Full;
        $message = $isFull
            ? "Pesanan {$queueLabel} dibatalkan penuh."
            : "Pembatalan sebagian pesanan {$queueLabel} berhasil disimpan.";

        if ($kitchenCorrection !== null) {
            $message .= ' Slip koreksi dapur siap dicetak ke RawBT.';
        }

        return response()->json([
            'order' => CashierQueueController::serializeOrder($refund->order),
            'refund' => [
                'id' => $refund->id,
                'order_id' => $refund->order_id,
                'refund_type' => $refund->refund_type->value,
                'refund_method' => $refund->refund_method->value,
                'refund_amount' => $refund->refund_amount,
                'reason' => $refund->reason,
                'cashier_name_snapshot' => $refund->cashier_name_snapshot,
                'owner_transfer_status' => $refund->owner_transfer_status?->value,
                'created_at' => $refund->created_at?->toIso8601String(),
                'items' => $refund->items
                    ->sortBy('id')
                    ->values()
                    ->map(static fn (OrderRefundItem $refundItem): array => [
                        'id' => $refundItem->id,
                        'order_item_id' => $refundItem->order_item_id,
                        'menu_name' => $refundItem->orderItem?->menu_name_snapshot,
                        'cancelled_quantity' => $refundItem->cancelled_quantity,
                        'refund_amount' => $refundItem->refund_amount,
                    ])
                    ->all(),
            ],
            'kitchen_correction' => $kitchenCorrection,
            'message' => $message,
        ]);
    }
}
