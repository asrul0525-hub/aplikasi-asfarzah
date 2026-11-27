<?php

namespace App\Http\Controllers\Customer;

use App\Enums\OrderStatus;
use App\Enums\TableType;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Services\OrderCreationService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

class OrderStatusController extends Controller
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly OrderCreationService $orderCreationService
    ) {}

    public function show(string $token): Response
    {
        $order = $this->findByTokenOrFail($token);
        $store = $this->settingsService->allForStore();

        return Inertia::render('Customer/OrderStatus', [
            'order' => $this->serializeOrder($order, $store),
            'store' => $this->publicStore($store),
            'serverNow' => now()->toIso8601String(),
            'reorderUrl' => $this->resolveReorderUrl($order),
        ]);
    }

    public function poll(string $token): JsonResponse
    {
        $order = $this->findByTokenOrFail($token);
        $store = $this->settingsService->allForStore();

        return response()
            ->json([
                'order' => $this->serializeOrder($order, $store),
                'store' => $this->publicStore($store),
                'server_now' => now()->toIso8601String(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function confirmReceived(Request $request, string $token): JsonResponse|RedirectResponse
    {
        $order = $this->findByTokenOrFail($token);
        $updatedOrder = $this->orderCreationService->confirmCustomerReceived($order);
        $store = $this->settingsService->allForStore();
        $message = 'Terima kasih! Konfirmasi penerimaan pesanan telah tercatat.';

        if ($request->expectsJson()) {
            return response()->json([
                'order' => $this->serializeOrder($updatedOrder, $store),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function flagDelayed(Request $request, string $token): JsonResponse|RedirectResponse
    {
        $order = $this->findByTokenOrFail($token);
        $updatedOrder = $this->orderCreationService->flagCustomerDelayed($order);
        $store = $this->settingsService->allForStore();
        $message = 'Laporan keterlambatan telah dikirim ke kasir.';

        if ($request->expectsJson()) {
            return response()->json([
                'order' => $this->serializeOrder($updatedOrder, $store),
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    private function findByTokenOrFail(string $token): Order
    {
        if (strlen($token) < 32) {
            abort(404);
        }

        return Order::query()
            ->with(['diningTable', 'items', 'latestPayment', 'refunds'])
            ->where('public_token', $token)
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $store
     * @return array<string, mixed>
     */
    private function serializeOrder(Order $order, array $store): array
    {
        $order->loadMissing(['diningTable', 'items', 'latestPayment', 'refunds']);

        $yellowMinutes = (int) ($store['warning_yellow_minutes'] ?? 15);
        $nowTimestamp = now()->getTimestamp();
        $paidTimestamp = $order->paid_at?->getTimestamp();

        $elapsedPaidMinutes = $paidTimestamp !== null
            ? intdiv(max(0, $nowTimestamp - $paidTimestamp), 60)
            : null;

        $canConfirmReceived = $order->customer_confirmed_at === null
            && in_array($order->status, [
                OrderStatus::Dibayar,
                OrderStatus::DicetakDapur,
                OrderStatus::SelesaiDiantar,
            ], true);

        $canFlagDelayed = $order->customer_delayed_flag_at === null
            && $paidTimestamp !== null
            && in_array($order->status, [
                OrderStatus::Dibayar,
                OrderStatus::DicetakDapur,
            ], true)
            && ($nowTimestamp - $paidTimestamp) >= ($yellowMinutes * 60);

        $payment = $order->latestPayment;

        return [
            'order_code' => $order->order_code,
            'public_token' => $order->public_token,
            'order_type' => $order->order_type->value,
            'table_name' => $order->diningTable?->nama,
            'table_code' => $order->diningTable?->kode_unik,
            'customer_name' => $order->customer_name,
            'status' => $order->status->value,
            'queue_number' => $order->queue_number,
            'queue_label' => $order->queue_number !== null
                ? '#'.str_pad((string) $order->queue_number, 3, '0', STR_PAD_LEFT)
                : null,
            'total_amount' => $order->total_amount,
            'refunded_amount' => $order->refunded_amount,
            'net_amount' => max(0, $order->total_amount - $order->refunded_amount),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'printed_at' => $order->printed_at?->toIso8601String(),
            'served_at' => $order->served_at?->toIso8601String(),
            'customer_confirmed_at' => $order->customer_confirmed_at?->toIso8601String(),
            'customer_delayed_flag_at' => $order->customer_delayed_flag_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'elapsed_paid_minutes' => $elapsedPaidMinutes,
            'can_confirm_received' => $canConfirmReceived,
            'can_flag_delayed' => $canFlagDelayed,
            'payment' => $payment ? [
                'method' => $payment->method->value,
                'status' => $payment->status->value,
                'amount' => $payment->amount,
                'qr_url' => $payment->qr_url,
                'qr_string' => $payment->qr_string,
                'expires_at' => $payment->expires_at?->toIso8601String(),
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ] : null,
            'items' => $order->items
                ->sortBy('id')
                ->values()
                ->map(fn (OrderItem $item) => [
                    'id' => $item->id,
                    'menu_name' => $item->menu_name_snapshot,
                    'unit_price' => $item->unit_price_snapshot,
                    'quantity' => $item->quantity,
                    'cancelled_quantity' => $item->cancelled_quantity,
                    'active_quantity' => max(0, $item->quantity - $item->cancelled_quantity),
                    'subtotal' => $item->subtotal,
                    'notes' => $item->notes,
                ])
                ->all(),
            'refunds' => $order->refunds
                ->sortBy('id')
                ->values()
                ->map(static fn (OrderRefund $refund): array => [
                    'id' => $refund->id,
                    'refund_type' => $refund->refund_type->value,
                    'refund_method' => $refund->refund_method->value,
                    'refund_amount' => $refund->refund_amount,
                    'reason' => $refund->reason,
                    'owner_transfer_status' => $refund->owner_transfer_status?->value,
                    'transferred_at' => $refund->transferred_at?->toIso8601String(),
                    'created_at' => $refund->created_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $store
     * @return array<string, mixed>
     */
    private function publicStore(array $store): array
    {
        return Arr::only($store, [
            'store_name',
            'unpaid_expiry_minutes',
            'warning_yellow_minutes',
            'warning_red_minutes',
        ]);
    }

    private function resolveReorderUrl(Order $order): string
    {
        if ($order->order_type === TableType::Takeaway || ! $order->diningTable) {
            return route('customer.order.takeaway', [], false);
        }

        return route('customer.order.table', ['kode' => $order->diningTable->kode_unik], false);
    }
}
