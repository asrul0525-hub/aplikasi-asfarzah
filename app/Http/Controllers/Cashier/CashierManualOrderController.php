<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cashier\ConfirmCashPaymentRequest;
use App\Http\Requests\Cashier\ConfirmFallbackNonCashRequest;
use App\Http\Requests\Cashier\StoreManualOrderRequest;
use App\Models\DiningTable;
use App\Models\Order;
use App\Services\CashierDutyService;
use App\Services\CashierPaymentService;
use App\Services\QueueNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CashierManualOrderController extends Controller
{
    public function __construct(
        private readonly CashierDutyService $cashierDutyService,
        private readonly CashierPaymentService $cashierPaymentService
    ) {}

    public function confirmCash(ConfirmCashPaymentRequest $request, Order $order): JsonResponse|RedirectResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);

        $paidOrder = $this->cashierPaymentService->confirmCashPayment(
            $order,
            (int) $request->validated('cash_received'),
            $cashierName
        );

        $queueLabel = QueueNumberService::formatQueueNumber($paidOrder->queue_number);
        $message = "Pembayaran tunai lunas. Antrian {$queueLabel} siap diproses.";

        return $this->orderResponse($request, $paidOrder, $message);
    }

    public function confirmFallbackNonCash(ConfirmFallbackNonCashRequest $request, Order $order): JsonResponse|RedirectResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);

        $paidOrder = $this->cashierPaymentService->confirmFallbackNonCash(
            $order,
            (string) $request->validated('fallback_channel'),
            $cashierName,
            $request->user()
        );

        $queueLabel = QueueNumberService::formatQueueNumber($paidOrder->queue_number);
        $message = "Pembayaran dialihkan ke Non-Tunai Cadangan. Antrian {$queueLabel} siap diproses.";

        return $this->orderResponse($request, $paidOrder, $message);
    }

    public function store(StoreManualOrderRequest $request): JsonResponse|RedirectResponse
    {
        $cashierName = $this->cashierDutyService->requireActiveCashierName($request);
        $validated = $request->validated();

        $table = DiningTable::query()
            ->whereKey((int) $validated['dining_table_id'])
            ->where('is_active', true)
            ->first();

        if (! $table) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Meja atau lokasi pesanan tidak ditemukan atau sedang non-aktif.',
            ]);
        }

        $method = PaymentMethod::from($validated['payment_method']);

        $order = $this->cashierPaymentService->createManualOrder(
            $table,
            $validated['items'],
            $method,
            $validated['customer_name'] ?? null,
            isset($validated['cash_received']) ? (int) $validated['cash_received'] : null,
            $validated['fallback_channel'] ?? null,
            $cashierName,
            $request->user()
        );

        if ($order->status === OrderStatus::Dibayar) {
            $queueLabel = QueueNumberService::formatQueueNumber($order->queue_number);
            $message = "Pesanan manual dibuat dan lunas. Antrian {$queueLabel}.";
        } else {
            $message = "Pesanan manual QRIS dibuat ({$order->order_code}). Tampilkan kode QRIS kepada pelanggan.";
        }

        return $this->orderResponse($request, $order, $message, 201);
    }

    private function orderResponse(
        Request $request,
        Order $order,
        string $message,
        int $status = 200
    ): JsonResponse|RedirectResponse {
        if ($request->expectsJson()) {
            $serialized = CashierQueueController::serializeOrder($order);

            return response()->json([
                'order' => $serialized,
                'payment' => $serialized['payment'],
                'message' => $message,
            ], $status);
        }

        return back()->with('success', $message);
    }
}
