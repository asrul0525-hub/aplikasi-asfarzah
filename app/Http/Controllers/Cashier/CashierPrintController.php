<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\OrderStatus;
use App\Exceptions\DuplicateKitchenPrintException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CashierDutyService;
use App\Services\KitchenPrintService;
use App\Services\QueueNumberService;
use App\Services\SettingsService;
use App\Services\ThermalReceiptFormatter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CashierPrintController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService,
        private readonly KitchenPrintService $kitchenPrintService,
        private readonly ThermalReceiptFormatter $formatter,
        private readonly SettingsService $settingsService
    ) {}

    public function printKitchen(Request $request, Order $order): JsonResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);

        try {
            $printedOrder = $this->kitchenPrintService->markPrintedToKitchen(
                $order,
                $cashierName,
                $request->user()
            );
        } catch (DuplicateKitchenPrintException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'ALREADY_PRINTED',
                'suggest_reprint' => true,
                'order' => $e->order ? CashierQueueController::serializeOrder($e->order) : null,
            ], 409);
        }

        $payload = $this->formatter->formatKitchenTicket($printedOrder, false);
        $queueLabel = QueueNumberService::formatQueueNumber($printedOrder->queue_number) ?? $printedOrder->order_code;

        return $this->receiptJsonResponse(
            $printedOrder,
            'kitchen',
            $payload,
            "Slip dapur {$queueLabel} siap dicetak."
        );
    }

    public function reprintKitchen(Request $request, Order $order): JsonResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $auditLog = $this->kitchenPrintService->recordReprint($order, $cashierName, $request->user());
        $freshOrder = $order->fresh(['diningTable', 'items', 'latestPayment'])
            ?? $order->loadMissing(['diningTable', 'items', 'latestPayment']);

        $payload = $this->formatter->formatKitchenTicket($freshOrder, true);
        $queueLabel = QueueNumberService::formatQueueNumber($freshOrder->queue_number) ?? $freshOrder->order_code;

        return $this->receiptJsonResponse(
            $freshOrder,
            'kitchen_reprint',
            $payload,
            "Slip cetak ulang dapur {$queueLabel} siap dikirim ke printer.",
            ['audit_log_id' => $auditLog->id]
        );
    }

    public function customerReceipt(Request $request, Order $order): JsonResponse
    {
        if (! in_array($order->status, [
            OrderStatus::Dibayar,
            OrderStatus::DicetakDapur,
            OrderStatus::SelesaiDiantar,
        ], true)) {
            throw ValidationException::withMessages([
                'order' => 'Struk pelanggan hanya tersedia untuk pesanan yang sudah lunas.',
            ]);
        }

        $order->loadMissing(['diningTable', 'items', 'latestPayment']);
        $payload = $this->formatter->formatCustomerReceipt($order, $this->settingsService->allForStore());
        $queueLabel = QueueNumberService::formatQueueNumber($order->queue_number) ?? $order->order_code;

        return $this->receiptJsonResponse(
            $order,
            'customer_receipt',
            $payload,
            "Struk pelanggan {$queueLabel} siap dicetak."
        );
    }

    public function markServed(Request $request, Order $order): JsonResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $servedOrder = $this->kitchenPrintService->markServed($order, $cashierName, $request->user());
        $queueLabel = QueueNumberService::formatQueueNumber($servedOrder->queue_number) ?? $servedOrder->order_code;

        return response()->json([
            'order' => CashierQueueController::serializeOrder($servedOrder),
            'message' => "Pesanan {$queueLabel} ditandai sudah diantar.",
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function receiptJsonResponse(
        Order $order,
        string $ticketType,
        string $payload,
        string $message,
        array $extra = []
    ): JsonResponse {
        return response()->json(array_merge([
            'order' => CashierQueueController::serializeOrder($order),
            'ticket_type' => $ticketType,
            'escpos_payload' => $payload,
            'escpos_base64' => base64_encode($payload),
            'preview_text' => ThermalReceiptFormatter::stripEscPos($payload),
            'message' => $message,
        ], $extra));
    }
}
