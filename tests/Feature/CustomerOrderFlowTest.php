<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TableType;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Services\OrderCreationService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_qr_table_and_takeaway_routes_lock_order_type(): void
    {
        $this->seed();

        $meja04 = DiningTable::create([
            'kode_unik' => 'meja-04',
            'nama' => 'Meja 04',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        DiningTable::create([
            'kode_unik' => 'meja-nonaktif',
            'nama' => 'Meja Nonaktif',
            'tipe' => TableType::DineIn,
            'is_active' => false,
        ]);

        $takeaway = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();

        $foodCategory = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $drinkCategory = MenuCategory::create([
            'name' => 'Minuman',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $emptyCategory = MenuCategory::create([
            'name' => 'Kategori Kosong',
            'sort_order' => 3,
            'is_active' => true,
        ]);

        $inactiveCategory = MenuCategory::create([
            'name' => 'Tersembunyi',
            'sort_order' => 4,
            'is_active' => false,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $foodCategory->id,
            'name' => 'Nasi Goreng Spesial',
            'description' => 'Dengan telur mata sapi',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $sateHabis = MenuItem::create([
            'menu_category_id' => $foodCategory->id,
            'name' => 'Sate Ayam Madura',
            'harga' => 30000,
            'is_available' => false,
            'is_active' => true,
        ]);

        MenuItem::create([
            'menu_category_id' => $foodCategory->id,
            'name' => 'Menu Arsip',
            'harga' => 15000,
            'is_available' => true,
            'is_active' => false,
        ]);

        $esTeh = MenuItem::create([
            'menu_category_id' => $drinkCategory->id,
            'name' => 'Es Teh Manis',
            'harga' => 6000,
            'is_available' => true,
            'is_active' => true,
        ]);

        MenuItem::create([
            'menu_category_id' => $emptyCategory->id,
            'name' => 'Item Nonaktif Di Kategori Kosong',
            'harga' => 12000,
            'is_available' => true,
            'is_active' => false,
        ]);

        MenuItem::create([
            'menu_category_id' => $inactiveCategory->id,
            'name' => 'Menu Kategori Nonaktif',
            'harga' => 18000,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Dine-in QR route renders active catalog with locked dine_in table and no Midtrans secrets
        $this->get('/order/meja/meja-04')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Menu')
                ->where('table.id', $meja04->id)
                ->where('table.kode_unik', 'meja-04')
                ->where('table.nama', 'Meja 04')
                ->where('table.tipe', 'dine_in')
                ->where('store.store_name', 'Warung Asfarzah')
                ->has('store.unpaid_expiry_minutes')
                ->has('store.warning_yellow_minutes')
                ->has('store.warning_red_minutes')
                ->missing('store.midtrans_server_key')
                ->missing('store.midtrans_client_key')
                ->has('categories', 2)
                ->where('categories.0.id', $foodCategory->id)
                ->where('categories.1.id', $drinkCategory->id)
                ->has('menuItems', 3)
                ->where('menuItems.0.id', $nasiGoreng->id)
                ->where('menuItems.0.is_available', true)
                ->where('menuItems.1.id', $sateHabis->id)
                ->where('menuItems.1.is_available', false)
                ->where('menuItems.2.id', $esTeh->id)
            );

        // Takeaway QR route renders catalog locked to takeaway counter
        $this->get('/order/takeaway')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Menu')
                ->where('table.id', $takeaway->id)
                ->where('table.kode_unik', 'takeaway')
                ->where('table.tipe', 'takeaway')
            );

        // Unknown, inactive, or mismatched dine-in codes return friendly 404 page
        foreach (['/order/meja/tidak-ada', '/order/meja/meja-nonaktif', '/order/meja/takeaway'] as $invalidUrl) {
            $this->get($invalidUrl)
                ->assertNotFound()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Customer/UnavailableTable')
                    ->where('storeName', 'Warung Asfarzah')
                );
        }

        // Checkout with dine-in table locks order_type = dine_in even if client spoofs order_type
        $dineInResponse = $this->post('/order/checkout', [
            'table_code' => 'meja-04',
            'order_type' => 'takeaway',
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 1],
            ],
        ]);

        $dineInOrder = Order::query()->latest('id')->firstOrFail();
        $dineInResponse->assertRedirect(route('customer.order.status', ['token' => $dineInOrder->public_token], false));
        $this->assertSame(TableType::DineIn, $dineInOrder->order_type);
        $this->assertSame($meja04->id, $dineInOrder->dining_table_id);

        // Checkout with takeaway code locks order_type = takeaway even if client spoofs order_type
        $takeawayResponse = $this->post('/order/checkout', [
            'table_code' => 'takeaway',
            'order_type' => 'dine_in',
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [
                ['menu_item_id' => $esTeh->id, 'quantity' => 2],
            ],
        ]);

        $takeawayOrder = Order::query()->latest('id')->firstOrFail();
        $takeawayResponse->assertRedirect(route('customer.order.status', ['token' => $takeawayOrder->public_token], false));
        $this->assertSame(TableType::Takeaway, $takeawayOrder->order_type);
        $this->assertSame($takeaway->id, $takeawayOrder->dining_table_id);

        // Inactive table cannot be checked out
        $this->postJson('/order/checkout', [
            'table_code' => 'meja-nonaktif',
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('table_code');
    }

    public function test_checkout_ignores_client_price_and_rejects_unavailable_menu(): void
    {
        $this->seed();

        $meja01 = DiningTable::create([
            'kode_unik' => 'meja-01',
            'nama' => 'Meja 01',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $activeCategory = MenuCategory::create([
            'name' => 'Makanan Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $inactiveCategory = MenuCategory::create([
            'name' => 'Kategori Nonaktif',
            'sort_order' => 2,
            'is_active' => false,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $activeCategory->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $esTeh = MenuItem::create([
            'menu_category_id' => $activeCategory->id,
            'name' => 'Es Teh Manis',
            'harga' => 6000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $soldOutItem = MenuItem::create([
            'menu_category_id' => $activeCategory->id,
            'name' => 'Ayam Bakar Habis',
            'harga' => 28000,
            'is_available' => false,
            'is_active' => true,
        ]);

        $inactiveItem = MenuItem::create([
            'menu_category_id' => $activeCategory->id,
            'name' => 'Menu Nonaktif',
            'harga' => 20000,
            'is_available' => true,
            'is_active' => false,
        ]);

        $inactiveCategoryItem = MenuItem::create([
            'menu_category_id' => $inactiveCategory->id,
            'name' => 'Menu Kategori Tutup',
            'harga' => 18000,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Tampered client price fields must be completely ignored
        $response = $this->post('/order/checkout', [
            'table_code' => $meja01->kode_unik,
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'customer_name' => '  Budi  ',
            'total_amount' => 1,
            'items' => [
                [
                    'menu_item_id' => $nasiGoreng->id,
                    'quantity' => 2,
                    'harga' => 1,
                    'unit_price' => 1,
                    'subtotal' => 2,
                    'notes' => '  tidak pedas  ',
                ],
                [
                    'menu_item_id' => $esTeh->id,
                    'quantity' => 1,
                    'harga' => 1,
                    'notes' => '   ',
                ],
            ],
        ]);

        $order = Order::query()->with(['items', 'latestPayment'])->latest('id')->firstOrFail();
        $response->assertRedirect(route('customer.order.status', ['token' => $order->public_token], false));

        $this->assertSame(56000, $order->total_amount);
        $this->assertSame(0, $order->refunded_amount);
        $this->assertSame('Budi', $order->customer_name);
        $this->assertSame(OrderStatus::MenungguBayar, $order->status);
        $this->assertNull($order->queue_date);
        $this->assertNull($order->queue_number);
        $this->assertGreaterThanOrEqual(32, strlen($order->public_token));
        $this->assertNotEmpty($order->order_code);

        $this->assertCount(2, $order->items);
        $firstLine = $order->items->firstWhere('menu_item_id', $nasiGoreng->id);
        $secondLine = $order->items->firstWhere('menu_item_id', $esTeh->id);

        $this->assertSame('Nasi Goreng Spesial', $firstLine->menu_name_snapshot);
        $this->assertSame(25000, $firstLine->unit_price_snapshot);
        $this->assertSame(2, $firstLine->quantity);
        $this->assertSame(0, $firstLine->cancelled_quantity);
        $this->assertSame(50000, $firstLine->subtotal);
        $this->assertSame('tidak pedas', $firstLine->notes);

        $this->assertSame(6000, $secondLine->unit_price_snapshot);
        $this->assertSame(6000, $secondLine->subtotal);
        $this->assertNull($secondLine->notes);

        $payment = $order->latestPayment;
        $this->assertNotNull($payment);
        $this->assertSame(PaymentMethod::QrisMidtrans, $payment->method);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(56000, $payment->amount);
        $this->assertNotNull($payment->expires_at);

        $orderCountBeforeRejections = Order::count();

        // Sold-out, inactive menu, or inactive category menu must be rejected
        foreach ([$soldOutItem, $inactiveItem, $inactiveCategoryItem] as $blockedItem) {
            $this->postJson('/order/checkout', [
                'table_code' => $meja01->kode_unik,
                'payment_method' => PaymentMethod::QrisMidtrans->value,
                'items' => [
                    ['menu_item_id' => $blockedItem->id, 'quantity' => 1],
                ],
            ])->assertStatus(422)->assertJsonValidationErrors('items');
        }

        // Public customers cannot choose manual_non_cash
        $this->postJson('/order/checkout', [
            'table_code' => $meja01->kode_unik,
            'payment_method' => PaymentMethod::ManualNonCash->value,
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('payment_method');

        // Empty items and invalid quantity must be rejected
        $this->postJson('/order/checkout', [
            'table_code' => $meja01->kode_unik,
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->postJson('/order/checkout', [
            'table_code' => $meja01->kode_unik,
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 0],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');

        // Fractional quantity string must be rejected both via HTTP and direct service call
        $this->postJson('/order/checkout', [
            'table_code' => $meja01->kode_unik,
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => '1.5'],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');

        $fractionalRejected = false;
        try {
            app(OrderCreationService::class)->createOrder(
                $meja01,
                [['menu_item_id' => $nasiGoreng->id, 'quantity' => '1.5']],
                PaymentMethod::QrisMidtrans
            );
        } catch (ValidationException $e) {
            $fractionalRejected = array_key_exists('items', $e->errors());
        }
        $this->assertTrue($fractionalRejected, 'Direct service call must reject fractional quantity strings.');

        $this->assertSame($orderCountBeforeRejections, Order::count());
    }

    public function test_cash_checkout_creates_menunggu_tunai_with_null_queue_number(): void
    {
        $this->seed();

        app(SettingsService::class)->updateMany([
            'unpaid_expiry_minutes' => 10,
        ]);

        $category = MenuCategory::create([
            'name' => 'Berkuah',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $sotoAyam = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Soto Ayam Lamongan',
            'harga' => 22000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $response = $this->post('/order/checkout', [
            'table_code' => 'takeaway',
            'payment_method' => PaymentMethod::Cash->value,
            'customer_name' => '  Andi  ',
            'items' => [
                ['menu_item_id' => $sotoAyam->id, 'quantity' => 2, 'notes' => 'tanpa seledri'],
            ],
        ]);

        $order = Order::query()->with(['latestPayment', 'items'])->latest('id')->firstOrFail();
        $response->assertRedirect(route('customer.order.status', ['token' => $order->public_token], false));

        $this->assertSame(TableType::Takeaway, $order->order_type);
        $this->assertSame('Andi', $order->customer_name);
        $this->assertSame(OrderStatus::MenungguTunai, $order->status);
        $this->assertSame(44000, $order->total_amount);
        $this->assertNull($order->queue_date);
        $this->assertNull($order->queue_number);
        $this->assertNull($order->paid_at);

        $payment = $order->latestPayment;
        $this->assertNotNull($payment);
        $this->assertSame(PaymentMethod::Cash, $payment->method);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(44000, $payment->amount);
        $this->assertNotNull($payment->expires_at);

        $diffSeconds = $payment->expires_at->getTimestamp() - $order->created_at->getTimestamp();
        $this->assertGreaterThanOrEqual(9 * 60, $diffSeconds);
        $this->assertLessThanOrEqual(11 * 60, $diffSeconds);

        $this->get("/pesanan/{$order->public_token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/OrderStatus')
                ->where('order.status', OrderStatus::MenungguTunai->value)
                ->where('order.queue_number', null)
                ->where('order.queue_label', null)
                ->where('order.can_confirm_received', false)
                ->where('order.can_flag_delayed', false)
                ->where('reorderUrl', '/order/takeaway')
            );
    }

    public function test_public_status_requires_valid_unguessable_token_and_delayed_flag_respects_threshold(): void
    {
        $this->seed();

        $meja04 = DiningTable::create([
            'kode_unik' => 'meja-04',
            'nama' => 'Meja 04',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Even if a short token exists in DB, endpoints must enforce >= 32 char public tokens
        $shortTokenOrder = Order::create([
            'order_code' => 'ASF-SHORT-01',
            'public_token' => 'short-token-under-32',
            'order_type' => TableType::DineIn,
            'dining_table_id' => $meja04->id,
            'status' => OrderStatus::Dibayar,
            'total_amount' => 25000,
            'paid_at' => now()->subMinutes(20),
        ]);

        $unknownLongToken = str_repeat('a', 48);

        foreach ([$shortTokenOrder->public_token, $unknownLongToken] as $blockedToken) {
            $this->get("/pesanan/{$blockedToken}")->assertNotFound();
            $this->getJson("/pesanan/{$blockedToken}/status")->assertNotFound();
            $this->postJson("/pesanan/{$blockedToken}/confirm-received")->assertNotFound();
            $this->postJson("/pesanan/{$blockedToken}/flag-delayed")->assertNotFound();
        }

        /** @var OrderCreationService $orderService */
        $orderService = app(OrderCreationService::class);
        $order = $orderService->createOrder(
            $meja04,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 2, 'notes' => 'sedang']],
            PaymentMethod::QrisMidtrans,
            'Sari'
        );

        $token = $order->public_token;
        $this->assertGreaterThanOrEqual(32, strlen($token));

        // Polling works for valid token with no-store private cache headers and zero internal leakage
        $pollPending = $this->getJson("/pesanan/{$token}/status")->assertOk();
        $cacheControl = (string) $pollPending->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);

        $pollPending->assertJsonPath('order.status', OrderStatus::MenungguBayar->value)
            ->assertJsonPath('order.can_confirm_received', false)
            ->assertJsonPath('order.can_flag_delayed', false)
            ->assertJsonMissingPath('order.created_by_user_id')
            ->assertJsonMissingPath('order.payment.gateway_payload');

        // Unpaid order cannot confirm received or flag delayed
        $this->postJson("/pesanan/{$token}/confirm-received")->assertStatus(422)->assertJsonValidationErrors('order');
        $this->postJson("/pesanan/{$token}/flag-delayed")->assertStatus(422)->assertJsonValidationErrors('order');
        $this->assertNull($order->fresh()->customer_confirmed_at);
        $this->assertNull($order->fresh()->customer_delayed_flag_at);

        // Mark order paid at 14m59s ago (1 second shy of 15-minute yellow threshold)
        $order->update([
            'status' => OrderStatus::Dibayar,
            'queue_date' => now()->toDateString(),
            'queue_number' => 14,
            'paid_at' => now()->subSeconds((15 * 60) - 1),
        ]);
        $order->latestPayment()->update([
            'status' => PaymentStatus::Paid,
            'paid_at' => $order->paid_at,
        ]);

        // Also simulate 1 partially cancelled item to verify net_amount and active_quantity serialization
        $orderItem = $order->items()->firstOrFail();
        $orderItem->update(['cancelled_quantity' => 1]);
        $order->update(['refunded_amount' => 25000]);

        $this->get("/pesanan/{$token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/OrderStatus')
                ->where('order.queue_label', '#014')
                ->where('order.net_amount', 25000)
                ->where('order.items.0.active_quantity', 1)
                ->where('order.can_confirm_received', true)
                ->where('order.can_flag_delayed', false)
                ->where('reorderUrl', '/order/meja/meja-04')
            );

        // Threshold not yet met -> flag-delayed rejected
        $this->postJson("/pesanan/{$token}/flag-delayed")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');
        $this->assertNull($order->fresh()->customer_delayed_flag_at);

        // Move paid_at to >= 15 minutes ago and advance to DICETAK_DAPUR
        $order->update([
            'status' => OrderStatus::DicetakDapur,
            'paid_at' => now()->subMinutes(15),
        ]);

        $this->getJson("/pesanan/{$token}/status")
            ->assertOk()
            ->assertJsonPath('order.can_flag_delayed', true)
            ->assertJsonPath('order.elapsed_paid_minutes', 15);

        // Flag delayed succeeds without altering order status
        $flagResponse = $this->postJson("/pesanan/{$token}/flag-delayed")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value)
            ->assertJsonPath('order.can_flag_delayed', false);

        $firstDelayedAt = $order->fresh()->customer_delayed_flag_at;
        $this->assertNotNull($firstDelayedAt);
        $this->assertSame(OrderStatus::DicetakDapur, $order->fresh()->status);

        // Repeating flag-delayed is idempotent
        $this->travel(5)->seconds();
        $this->postJson("/pesanan/{$token}/flag-delayed")->assertOk();
        $this->assertSame($firstDelayedAt->getTimestamp(), $order->fresh()->customer_delayed_flag_at->getTimestamp());

        // Confirm received succeeds without changing status to SELESAI_DIANTAR
        $this->postJson("/pesanan/{$token}/confirm-received")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value)
            ->assertJsonPath('order.can_confirm_received', false);

        $firstConfirmedAt = $order->fresh()->customer_confirmed_at;
        $this->assertNotNull($firstConfirmedAt);
        $this->assertSame(OrderStatus::DicetakDapur, $order->fresh()->status);

        // Repeating confirm-received is idempotent
        $this->travel(5)->seconds();
        $this->postJson("/pesanan/{$token}/confirm-received")->assertOk();
        $this->assertSame($firstConfirmedAt->getTimestamp(), $order->fresh()->customer_confirmed_at->getTimestamp());

        // Also test standard form POST redirect with flash success
        $anotherOrder = $orderService->createOrder(
            $meja04,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans
        );
        $anotherOrder->update([
            'status' => OrderStatus::Dibayar,
            'queue_date' => now()->toDateString(),
            'queue_number' => 15,
            'paid_at' => now()->subMinutes(16),
        ]);

        $this->from("/pesanan/{$anotherOrder->public_token}")
            ->post("/pesanan/{$anotherOrder->public_token}/confirm-received")
            ->assertRedirect("/pesanan/{$anotherOrder->public_token}")
            ->assertSessionHas('success');

        $this->assertNotNull($anotherOrder->fresh()->customer_confirmed_at);

        // Served orders (SELESAI_DIANTAR) cannot be flagged as delayed
        $anotherOrder->update(['status' => OrderStatus::SelesaiDiantar, 'served_at' => now()]);
        $this->postJson("/pesanan/{$anotherOrder->public_token}/flag-delayed")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');
    }
}
