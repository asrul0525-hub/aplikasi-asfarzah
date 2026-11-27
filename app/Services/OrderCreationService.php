<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\DiningTable;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderCreationService
{
    public function __construct(
        private readonly SettingsService $settingsService,
        private readonly MidtransService $midtransService
    ) {}

    /**
     * Create a new customer or manual order using server-verified prices and table locking.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function createOrder(
        DiningTable $table,
        array $items,
        PaymentMethod $paymentMethod,
        ?string $customerName = null,
        ?User $createdBy = null,
        ?string $cashierNameSnapshot = null
    ): Order {
        $order = DB::transaction(function () use (
            $table,
            $items,
            $paymentMethod,
            $customerName,
            $createdBy,
            $cashierNameSnapshot
        ): Order {
            $freshTable = DiningTable::query()->find($table->id);
            if (! $freshTable || ! $freshTable->is_active) {
                throw ValidationException::withMessages([
                    'table_code' => 'Meja atau lokasi pesanan sedang tidak aktif.',
                ]);
            }

            if ($items === []) {
                throw ValidationException::withMessages([
                    'items' => 'Pilih minimal 1 menu sebelum melanjutkan pesanan.',
                ]);
            }

            $menuIds = collect($items)
                ->map(fn (mixed $item): ?int => is_array($item) ? $this->parsePositiveInt($item['menu_item_id'] ?? null) : null)
                ->filter(static fn (?int $id): bool => $id !== null)
                ->unique()
                ->values();

            $menus = MenuItem::query()
                ->with('category')
                ->whereIn('id', $menuIds)
                ->get()
                ->keyBy('id');

            $totalAmount = 0;
            $itemSnapshots = [];

            foreach ($items as $item) {
                $menuId = is_array($item) ? $this->parsePositiveInt($item['menu_item_id'] ?? null) : null;
                $menu = $menuId !== null ? $menus->get($menuId) : null;

                if (! $menu) {
                    throw ValidationException::withMessages([
                        'items' => 'Menu yang dipilih tidak ditemukan.',
                    ]);
                }

                if (! $menu->is_active || ! ($menu->category?->is_active ?? false) || ! $menu->is_available) {
                    throw ValidationException::withMessages([
                        'items' => "Menu \"{$menu->name}\" sedang habis atau tidak tersedia.",
                    ]);
                }

                $qty = $this->parsePositiveInt($item['quantity'] ?? null);
                if ($qty === null) {
                    throw ValidationException::withMessages([
                        'items' => "Jumlah pesanan untuk \"{$menu->name}\" minimal 1 porsi.",
                    ]);
                }

                $unitPrice = (int) $menu->harga;
                if ($unitPrice < 1) {
                    throw ValidationException::withMessages([
                        'items' => "Harga menu \"{$menu->name}\" tidak valid.",
                    ]);
                }

                $subtotal = $unitPrice * $qty;
                $totalAmount += $subtotal;

                $rawNotes = isset($item['notes']) && is_string($item['notes']) ? trim($item['notes']) : '';

                $itemSnapshots[] = [
                    'menu_item_id' => $menu->id,
                    'menu_name_snapshot' => $menu->name,
                    'unit_price_snapshot' => $unitPrice,
                    'quantity' => $qty,
                    'cancelled_quantity' => 0,
                    'subtotal' => $subtotal,
                    'notes' => $rawNotes !== '' ? $rawNotes : null,
                ];
            }

            if ($totalAmount <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Total pesanan harus lebih dari Rp 0.',
                ]);
            }

            $initialStatus = match ($paymentMethod) {
                PaymentMethod::Cash => OrderStatus::MenungguTunai,
                PaymentMethod::QrisMidtrans, PaymentMethod::ManualNonCash => OrderStatus::MenungguBayar,
            };

            $trimmedCustomer = is_string($customerName) ? trim($customerName) : '';
            $trimmedCashier = is_string($cashierNameSnapshot) ? trim($cashierNameSnapshot) : '';

            $order = Order::create([
                'order_code' => $this->generateUniqueOrderCode(),
                'public_token' => $this->generateUniquePublicToken(),
                'order_type' => $freshTable->tipe,
                'dining_table_id' => $freshTable->id,
                'customer_name' => $trimmedCustomer !== '' ? $trimmedCustomer : null,
                'queue_date' => null,
                'queue_number' => null,
                'status' => $initialStatus,
                'total_amount' => $totalAmount,
                'refunded_amount' => 0,
                'cashier_name_snapshot' => $trimmedCashier !== '' ? $trimmedCashier : null,
                'created_by_user_id' => $createdBy?->id,
            ]);

            $order->items()->createMany($itemSnapshots);

            $expiryMinutes = max(1, (int) ($this->settingsService->allForStore()['unpaid_expiry_minutes'] ?? 15));

            Payment::create([
                'order_id' => $order->id,
                'method' => $paymentMethod,
                'status' => PaymentStatus::Pending,
                'amount' => $totalAmount,
                'cashier_name_snapshot' => $trimmedCashier !== '' ? $trimmedCashier : null,
                'expires_at' => now()->addMinutes($expiryMinutes),
            ]);

            return $order->load(['diningTable', 'items', 'latestPayment']);
        });

        if (
            $paymentMethod === PaymentMethod::QrisMidtrans
            && trim((string) $this->settingsService->midtransConfig()['server_key']) !== ''
        ) {
            try {
                $this->midtransService->createQrisCharge($order);
            } catch (\Throwable $e) {
                Log::warning("Midtrans QRIS charge gagal untuk pesanan {$order->order_code}: {$e->getMessage()}");

                $payment = $order->payments()
                    ->where('method', PaymentMethod::QrisMidtrans)
                    ->where('status', PaymentStatus::Pending)
                    ->latest('id')
                    ->first();

                if ($payment) {
                    $existingPayload = is_array($payment->gateway_payload) ? $payment->gateway_payload : [];
                    $payment->forceFill([
                        'gateway_payload' => array_merge($existingPayload, [
                            'charge_error' => $e->getMessage(),
                        ]),
                    ])->save();
                }
            }

            return $order->fresh(['diningTable', 'items', 'latestPayment']);
        }

        return $order;
    }

    /**
     * Record customer receipt confirmation without modifying cashier-controlled order status.
     */
    public function confirmCustomerReceived(Order $order): Order
    {
        if (! in_array($order->status, [
            OrderStatus::Dibayar,
            OrderStatus::DicetakDapur,
            OrderStatus::SelesaiDiantar,
        ], true)) {
            throw ValidationException::withMessages([
                'order' => 'Konfirmasi penerimaan hanya tersedia untuk pesanan yang sudah dibayar.',
            ]);
        }

        if ($order->customer_confirmed_at === null) {
            $order->forceFill([
                'customer_confirmed_at' => now(),
            ])->save();
        }

        return $order->fresh(['diningTable', 'items', 'latestPayment']);
    }

    /**
     * Record customer delay alert once the configured yellow threshold has elapsed.
     */
    public function flagCustomerDelayed(Order $order): Order
    {
        if (! in_array($order->status, [
            OrderStatus::Dibayar,
            OrderStatus::DicetakDapur,
        ], true) || $order->paid_at === null) {
            throw ValidationException::withMessages([
                'order' => 'Laporan keterlambatan hanya tersedia untuk pesanan aktif yang sedang diproses.',
            ]);
        }

        $yellowMinutes = (int) ($this->settingsService->allForStore()['warning_yellow_minutes'] ?? 15);
        $elapsedSeconds = now()->getTimestamp() - $order->paid_at->getTimestamp();

        if ($elapsedSeconds < ($yellowMinutes * 60)) {
            throw ValidationException::withMessages([
                'order' => "Laporan keterlambatan baru aktif setelah menunggu minimal {$yellowMinutes} menit sejak pembayaran lunas.",
            ]);
        }

        if ($order->customer_delayed_flag_at === null) {
            $order->forceFill([
                'customer_delayed_flag_at' => now(),
            ])->save();
        }

        return $order->fresh(['diningTable', 'items', 'latestPayment']);
    }

    private function parsePositiveInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value >= 1 ? $value : null;
        }

        if (is_string($value) && ctype_digit($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            return $parsed !== false ? $parsed : null;
        }

        return null;
    }

    private function generateUniquePublicToken(): string
    {
        do {
            $token = bin2hex(random_bytes(24));
        } while (Order::query()->where('public_token', $token)->exists());

        return $token;
    }

    private function generateUniqueOrderCode(): string
    {
        do {
            $code = 'ASF-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
        } while (Order::query()->where('order_code', $code)->exists());

        return $code;
    }
}
