<?php

namespace App\Http\Controllers\Cashier;

use App\Enums\OrderStatus;
use App\Enums\TableType;
use App\Http\Controllers\Controller;
use App\Models\CashierDutyLog;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\CashierDutyService;
use App\Services\QueueNumberService;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CashierQueueController extends Controller
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly CashierDutyService $cashierDutyService
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();

        $dutyHistory = $user
            ? CashierDutyLog::query()
                ->where('user_id', $user->id)
                ->whereBetween('started_at', [$startOfDay, $endOfDay])
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (CashierDutyLog $log): array => [
                    'id' => $log->id,
                    'cashier_name' => $log->cashier_name,
                    'started_at' => $log->started_at?->toIso8601String(),
                    'ended_at' => $log->ended_at?->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        $tables = DiningTable::query()
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN tipe = ? THEN 0 ELSE 1 END', [TableType::Takeaway->value])
            ->orderBy('nama')
            ->get()
            ->map(fn (DiningTable $table): array => [
                'id' => $table->id,
                'kode_unik' => $table->kode_unik,
                'nama' => $table->nama,
                'tipe' => $table->tipe->value,
            ])
            ->values()
            ->all();

        $categories = MenuCategory::query()
            ->where('is_active', true)
            ->whereHas('menuItems', fn (Builder $query): Builder => $query->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'sort_order'])
            ->map(fn (MenuCategory $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'sort_order' => $category->sort_order,
            ])
            ->values()
            ->all();

        $activeCategoryIds = collect($categories)->pluck('id');

        $menuItems = MenuItem::query()
            ->select('menu_items.*')
            ->join('menu_categories', 'menu_categories.id', '=', 'menu_items.menu_category_id')
            ->where('menu_items.is_active', true)
            ->where('menu_categories.is_active', true)
            ->whereIn('menu_items.menu_category_id', $activeCategoryIds)
            ->orderBy('menu_categories.sort_order')
            ->orderBy('menu_categories.name')
            ->orderBy('menu_items.name')
            ->get()
            ->map(fn (MenuItem $item): array => [
                'id' => $item->id,
                'menu_category_id' => $item->menu_category_id,
                'name' => $item->name,
                'description' => $item->description,
                'harga' => $item->harga,
                'image_url' => $item->image_path ? Storage::disk('public')->url($item->image_path) : null,
                'is_available' => $item->is_available,
            ])
            ->values()
            ->all();

        return Inertia::render('Cashier/Dashboard', [
            'store' => $this->settingsService->allForStore(),
            'activeCashierName' => $this->cashierDutyService->getActiveCashierName($request),
            'dutyHistory' => $dutyHistory,
            'queues' => $this->buildQueuesPayload(),
            'serverNow' => now()->toIso8601String(),
            'tables' => $tables,
            'categories' => $categories,
            'menuItems' => $menuItems,
        ]);
    }

    public function poll(Request $request): JsonResponse
    {
        $menuAvailability = MenuItem::query()
            ->where('is_active', true)
            ->pluck('is_available', 'id')
            ->map(static fn (mixed $available): bool => (bool) $available)
            ->all();

        return response()
            ->json([
                'active_cashier_name' => $this->cashierDutyService->getActiveCashierName($request),
                'queues' => $this->buildQueuesPayload(),
                'menu_availability' => (object) $menuAvailability,
                'server_now' => now()->toIso8601String(),
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Build the chronological queue groups for the cashier workspace.
     *
     * @return array{
     *     paidReady: array<int, array<string, mixed>>,
     *     cooking: array<int, array<string, mixed>>,
     *     awaitingCash: array<int, array<string, mixed>>,
     *     awaitingQris: array<int, array<string, mixed>>,
     *     completedToday: array<int, array<string, mixed>>,
     * }
     */
    public function buildQueuesPayload(): array
    {
        $startOfDay = now()->startOfDay();
        $endOfDay = now()->endOfDay();

        $paidReady = $this->queryOrdersForStatus(OrderStatus::Dibayar)
            ->orderBy('paid_at')
            ->orderBy('queue_number')
            ->get();

        $cooking = $this->queryOrdersForStatus(OrderStatus::DicetakDapur)
            ->orderBy('paid_at')
            ->orderBy('queue_number')
            ->get();

        $awaitingCash = $this->queryOrdersForStatus(OrderStatus::MenungguTunai)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $awaitingQris = $this->queryOrdersForStatus(OrderStatus::MenungguBayar)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $completedToday = $this->queryOrdersForStatus(OrderStatus::SelesaiDiantar)
            ->where(function (Builder $query) use ($startOfDay, $endOfDay): void {
                $query->whereBetween('served_at', [$startOfDay, $endOfDay])
                    ->orWhere(function (Builder $fallbackQuery) use ($startOfDay, $endOfDay): void {
                        $fallbackQuery->whereNull('served_at')
                            ->whereBetween('paid_at', [$startOfDay, $endOfDay]);
                    });
            })
            ->orderByDesc('served_at')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        $mapOrders = static fn ($orders): array => $orders
            ->map(static fn (Order $order): array => self::serializeOrder($order))
            ->values()
            ->all();

        return [
            'paidReady' => $mapOrders($paidReady),
            'cooking' => $mapOrders($cooking),
            'awaitingCash' => $mapOrders($awaitingCash),
            'awaitingQris' => $mapOrders($awaitingQris),
            'completedToday' => $mapOrders($completedToday),
        ];
    }

    /**
     * Serialize an order with items and safe payment metadata for cashier UI and JSON responses.
     *
     * @return array<string, mixed>
     */
    public static function serializeOrder(Order $order): array
    {
        $order->loadMissing(['diningTable', 'items', 'latestPayment']);
        $payment = $order->latestPayment;

        return [
            'id' => $order->id,
            'order_code' => $order->order_code,
            'public_token' => $order->public_token,
            'order_type' => $order->order_type->value,
            'dining_table_id' => $order->dining_table_id,
            'table_name' => $order->diningTable?->nama,
            'table_code' => $order->diningTable?->kode_unik,
            'customer_name' => $order->customer_name,
            'status' => $order->status->value,
            'queue_date' => $order->queue_date?->toDateString(),
            'queue_number' => $order->queue_number,
            'queue_label' => QueueNumberService::formatQueueNumber($order->queue_number),
            'total_amount' => $order->total_amount,
            'refunded_amount' => $order->refunded_amount,
            'net_amount' => max(0, $order->total_amount - $order->refunded_amount),
            'cashier_name_snapshot' => $order->cashier_name_snapshot,
            'customer_confirmed_at' => $order->customer_confirmed_at?->toIso8601String(),
            'customer_delayed_flag_at' => $order->customer_delayed_flag_at?->toIso8601String(),
            'paid_at' => $order->paid_at?->toIso8601String(),
            'printed_at' => $order->printed_at?->toIso8601String(),
            'served_at' => $order->served_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'payment' => self::serializePayment($payment),
            'items' => $order->items
                ->sortBy('id')
                ->values()
                ->map(static fn (OrderItem $item): array => [
                    'id' => $item->id,
                    'menu_item_id' => $item->menu_item_id,
                    'menu_name' => $item->menu_name_snapshot,
                    'unit_price' => $item->unit_price_snapshot,
                    'quantity' => $item->quantity,
                    'cancelled_quantity' => $item->cancelled_quantity,
                    'active_quantity' => max(0, $item->quantity - $item->cancelled_quantity),
                    'subtotal' => $item->subtotal,
                    'notes' => $item->notes,
                ])
                ->all(),
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    private static function serializePayment(?Payment $payment): ?array
    {
        if (! $payment) {
            return null;
        }

        $chargeError = is_array($payment->gateway_payload)
            ? ($payment->gateway_payload['charge_error'] ?? null)
            : null;

        return [
            'id' => $payment->id,
            'method' => $payment->method->value,
            'fallback_channel' => $payment->fallback_channel,
            'status' => $payment->status->value,
            'amount' => $payment->amount,
            'cash_received' => $payment->cash_received,
            'change_amount' => $payment->change_amount,
            'gateway_reference' => $payment->gateway_reference,
            'qr_url' => $payment->qr_url,
            'qr_string' => $payment->qr_string,
            'charge_error' => is_string($chargeError) ? $chargeError : null,
            'cashier_name_snapshot' => $payment->cashier_name_snapshot,
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'paid_at' => $payment->paid_at?->toIso8601String(),
        ];
    }

    /**
     * @return Builder<Order>
     */
    private function queryOrdersForStatus(OrderStatus $status): Builder
    {
        return Order::query()
            ->with(['diningTable', 'items', 'latestPayment'])
            ->where('status', $status);
    }
}
