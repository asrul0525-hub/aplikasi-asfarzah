<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\CashierDutyLog;
use App\Models\DailyQueueCounter;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use App\Services\OrderCreationService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashierOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_can_switch_duty_name_without_logout_and_logs_history(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $table = DiningTable::create([
            'kode_unik' => 'meja-01',
            'nama' => 'Meja 01',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $menuItem = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        $cashOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            PaymentMethod::Cash,
            'Pelanggan Tunai'
        );
        $qrisOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Pelanggan QRIS'
        );

        // Guest requests are redirected to /login
        $this->get('/kasir')->assertRedirect('/login');
        $this->get('/kasir/poll')->assertRedirect('/login');
        $this->post('/kasir/duty-name', ['cashier_name' => 'Rina'])->assertRedirect('/login');
        $this->post("/kasir/orders/{$cashOrder->id}/confirm-cash", ['cash_received' => 25000])->assertRedirect('/login');
        $this->post("/kasir/orders/{$qrisOrder->id}/fallback-non-cash", ['fallback_channel' => 'EDC'])->assertRedirect('/login');
        $this->post('/kasir/manual-orders', [
            'dining_table_id' => $table->id,
            'payment_method' => PaymentMethod::Cash->value,
            'cash_received' => 25000,
            'items' => [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
        ])->assertRedirect('/login');

        // Before Nama Kasir Jaga is filled, operational mutations are rejected with 422 on cashier_name
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$cashOrder->id}/confirm-cash", [
                'cash_received' => 25000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$qrisOrder->id}/fallback-non-cash", [
                'fallback_channel' => 'Transfer BCA',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $table->id,
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => 25000,
                'items' => [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        // Switch duty name to "Rina"
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Rina')
            ->assertJsonPath('duty_log.cashier_name', 'Rina');

        $this->assertAuthenticatedAs($cashier);
        $this->assertSame('Rina', session('active_cashier_name'));

        $rinaLog = CashierDutyLog::query()
            ->where('user_id', $cashier->id)
            ->where('cashier_name', 'Rina')
            ->first();

        $this->assertNotNull($rinaLog);
        $this->assertNull($rinaLog->ended_at);

        $firstAudit = OrderAuditLog::query()
            ->where('action', 'cashier_duty_switched')
            ->where('cashier_name_snapshot', 'Rina')
            ->latest('id')
            ->first();

        $this->assertNotNull($firstAudit);
        $this->assertSame($cashier->id, $firstAudit->actor_user_id);
        $this->assertNull($firstAudit->metadata['previous_cashier_name'] ?? null);
        $this->assertSame('Rina', $firstAudit->metadata['new_cashier_name'] ?? null);

        // Idempotent switch to same name "Rina" should not create extra log rows
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Rina');

        $this->assertSame(1, CashierDutyLog::query()->where('user_id', $cashier->id)->count());

        // Switch duty name to "Budi" without logging out
        $this->travel(1)->minutes();
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Budi'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Budi')
            ->assertJsonPath('duty_log.cashier_name', 'Budi');

        $this->assertAuthenticatedAs($cashier);
        $this->assertSame($cashier->id, auth()->id());
        $this->assertSame('Budi', session('active_cashier_name'));

        $this->assertNotNull($rinaLog->fresh()->ended_at);

        $openLogs = CashierDutyLog::query()
            ->where('user_id', $cashier->id)
            ->whereNull('ended_at')
            ->get();

        $this->assertCount(1, $openLogs);
        $this->assertSame('Budi', $openLogs->first()->cashier_name);

        $secondAudit = OrderAuditLog::query()
            ->where('action', 'cashier_duty_switched')
            ->where('cashier_name_snapshot', 'Budi')
            ->latest('id')
            ->first();

        $this->assertNotNull($secondAudit);
        $this->assertSame('Rina', $secondAudit->metadata['previous_cashier_name'] ?? null);
        $this->assertSame('Budi', $secondAudit->metadata['new_cashier_name'] ?? null);

        // Owner can also access /kasir/* routes and set their own duty name
        $this->actingAs($owner)
            ->get('/kasir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cashier/Dashboard')
                ->where('activeCashierName', null)
            );

        $this->actingAs($owner)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Pak Owner'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Pak Owner');

        $this->actingAs($owner)
            ->getJson('/kasir/poll')
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Pak Owner');
    }

    public function test_cashier_can_confirm_cash_and_compute_change_then_assign_queue(): void
    {
        $this->seed();

        $serverKey = 'SB-Mid-server-cashier-test';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $serverKey,
            'midtrans_is_production' => false,
        ]);

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::create([
            'kode_unik' => 'meja-02',
            'nama' => 'Meja 02',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $menuMain = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Ayam Bakar',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $menuSide = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Es Jeruk',
            'harga' => 10000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        $cashOrder = $orderCreationService->createOrder(
            $table,
            [
                ['menu_item_id' => $menuMain->id, 'quantity' => 1],
                ['menu_item_id' => $menuSide->id, 'quantity' => 1],
            ],
            PaymentMethod::Cash,
            'Dian'
        );
        $this->assertSame(35000, $cashOrder->total_amount);
        $this->assertSame(OrderStatus::MenungguTunai, $cashOrder->status);
        $this->assertNull($cashOrder->queue_number);

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Cash received < 35000 must fail with 422 on cash_received
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$cashOrder->id}/confirm-cash", [
                'cash_received' => 30000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cash_received');

        $this->assertSame(OrderStatus::MenungguTunai, $cashOrder->fresh()->status);
        $this->assertNull($cashOrder->fresh()->queue_number);

        // Cash received = 50000 succeeds -> change = 15000, DIBAYAR, queue #001
        $confirmResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$cashOrder->id}/confirm-cash", [
                'cash_received' => 50000,
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.queue_number', 1)
            ->assertJsonPath('order.queue_label', '#001')
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('payment.status', PaymentStatus::Paid->value)
            ->assertJsonPath('payment.cash_received', 50000)
            ->assertJsonPath('payment.change_amount', 15000)
            ->assertJsonPath('payment.cashier_name_snapshot', 'Rina');

        $freshOrder = $cashOrder->fresh('latestPayment');
        $this->assertSame(OrderStatus::Dibayar, $freshOrder->status);
        $this->assertSame(1, $freshOrder->queue_number);
        $this->assertSame('Rina', $freshOrder->cashier_name_snapshot);
        $this->assertSame(PaymentStatus::Paid, $freshOrder->latestPayment->status);
        $this->assertSame(50000, $freshOrder->latestPayment->cash_received);
        $this->assertSame(15000, $freshOrder->latestPayment->change_amount);
        $this->assertSame('Rina', $freshOrder->latestPayment->cashier_name_snapshot);

        // Re-confirming the same already-paid order is rejected (422) and does not advance queue counter
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$cashOrder->id}/confirm-cash", [
                'cash_received' => 50000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        $todayDate = $freshOrder->queue_date->toDateString();
        $this->assertSame(1, DailyQueueCounter::query()->findOrFail($todayDate)->last_number);

        // Subsequent QRIS order settled via Midtrans webhook on same day receives queue_number = 2
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'status_message' => 'QRIS transaction is created',
                'transaction_id' => 'midtrans-qris-seq-2',
                'gross_amount' => '25000.00',
                'payment_type' => 'qris',
                'transaction_status' => 'pending',
                'expiry_time' => now()->addMinutes(15)->format('Y-m-d H:i:s'),
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'method' => 'GET',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-qris-seq-2/qr-code',
                    ],
                ],
                'qr_string' => '00020101021226680016ID.CO.GOPAY.WWW',
            ], 200),
        ]);

        $qrisOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuMain->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Eko'
        );

        $signature = hash('sha512', $qrisOrder->order_code.'200'.'25000.00'.$serverKey);
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $qrisOrder->order_code,
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-qris-seq-2',
            'settlement_time' => now()->format('Y-m-d H:i:s'),
            'signature_key' => $signature,
        ])->assertOk();

        $this->assertSame(OrderStatus::Dibayar, $qrisOrder->fresh()->status);
        $this->assertSame(2, $qrisOrder->fresh()->queue_number);
        $this->assertSame(2, DailyQueueCounter::query()->findOrFail($todayDate)->last_number);
    }

    public function test_cashier_manual_order_supports_cash_qris_and_fallback_non_cash(): void
    {
        $this->seed();

        $serverKey = 'SB-Mid-server-manual-test';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $serverKey,
            'midtrans_is_production' => false,
            'unpaid_expiry_minutes' => 15,
        ]);

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $takeawayTable = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();
        $meja03 = DiningTable::create([
            'kode_unik' => 'meja-03',
            'nama' => 'Meja 03',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);
        $inactiveTable = DiningTable::create([
            'kode_unik' => 'meja-off',
            'nama' => 'Meja Nonaktif',
            'tipe' => TableType::DineIn,
            'is_active' => false,
        ]);

        $category = MenuCategory::create([
            'name' => 'Menu Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $soto = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Soto Ayam',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $esTeh = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Es Teh',
            'harga' => 5000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Inactive table rejected with 422
        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $inactiveTable->id,
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => 30000,
                'items' => [['menu_item_id' => $soto->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('dining_table_id');

        // 1. Manual cash with insufficient cash must return 422 and leave ZERO orphan orders/items/payments
        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $takeawayTable->id,
                'payment_method' => PaymentMethod::Cash->value,
                'customer_name' => 'Gagal Tunai',
                'cash_received' => 20000,
                'items' => [
                    ['menu_item_id' => $soto->id, 'quantity' => 1, 'notes' => 'tanpa bawang'],
                    ['menu_item_id' => $esTeh->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cash_received');

        $this->assertSame(0, Order::count());
        $this->assertSame(0, OrderItem::count());
        $this->assertSame(0, Payment::count());

        // 2. Manual cash valid -> 201, immediately DIBAYAR, queue #001, correct change
        $cashResponse = $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $takeawayTable->id,
                'payment_method' => PaymentMethod::Cash->value,
                'customer_name' => 'Walk-in Andi',
                'cash_received' => 50000,
                'items' => [
                    ['menu_item_id' => $soto->id, 'quantity' => 1, 'notes' => 'tanpa bawang'],
                    ['menu_item_id' => $esTeh->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.order_type', TableType::Takeaway->value)
            ->assertJsonPath('order.queue_number', 1)
            ->assertJsonPath('order.queue_label', '#001')
            ->assertJsonPath('order.total_amount', 30000)
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('payment.method', PaymentMethod::Cash->value)
            ->assertJsonPath('payment.status', PaymentStatus::Paid->value)
            ->assertJsonPath('payment.cash_received', 50000)
            ->assertJsonPath('payment.change_amount', 20000);

        $firstPaidOrder = Order::query()->whereKey($cashResponse->json('order.id'))->firstOrFail();

        // 3. Manual qris_midtrans (Http::fake /v2/charge) -> 201, MENUNGGU_BAYAR, queue_number = null, includes qr_url & qr_string
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'status_message' => 'QRIS transaction is created',
                'transaction_id' => 'midtrans-manual-qris-1',
                'gross_amount' => '25000.00',
                'payment_type' => 'qris',
                'transaction_status' => 'pending',
                'expiry_time' => now()->addMinutes(15)->format('Y-m-d H:i:s'),
                'actions' => [
                    [
                        'name' => 'generate-qr-code',
                        'method' => 'GET',
                        'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-manual-qris-1/qr-code',
                    ],
                ],
                'qr_string' => '00020101021226680016ID.CO.GOPAY.MANUAL',
            ], 200),
        ]);

        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $meja03->id,
                'payment_method' => PaymentMethod::QrisMidtrans->value,
                'customer_name' => 'Walk-in QRIS',
                'items' => [
                    ['menu_item_id' => $soto->id, 'quantity' => 1],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.status', OrderStatus::MenungguBayar->value)
            ->assertJsonPath('order.queue_number', null)
            ->assertJsonPath('payment.method', PaymentMethod::QrisMidtrans->value)
            ->assertJsonPath('payment.status', PaymentStatus::Pending->value)
            ->assertJsonPath('payment.qr_url', 'https://api.sandbox.midtrans.com/v2/qris/midtrans-manual-qris-1/qr-code')
            ->assertJsonPath('payment.qr_string', '00020101021226680016ID.CO.GOPAY.MANUAL');

        Http::assertSent(fn (HttpClientRequest $req): bool => $req->url() === 'https://api.sandbox.midtrans.com/v2/charge');

        // 4. Manual manual_non_cash (Transfer BCA) -> 201, DIBAYAR, queue #002, audit log recorded
        $this->travel(5)->seconds();
        $fallbackResponse = $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $meja03->id,
                'payment_method' => PaymentMethod::ManualNonCash->value,
                'fallback_channel' => 'Transfer BCA',
                'customer_name' => 'Walk-in Transfer',
                'items' => [
                    ['menu_item_id' => $soto->id, 'quantity' => 2],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.queue_number', 2)
            ->assertJsonPath('payment.method', PaymentMethod::ManualNonCash->value)
            ->assertJsonPath('payment.fallback_channel', 'Transfer BCA')
            ->assertJsonPath('payment.status', PaymentStatus::Paid->value);

        $secondPaidOrder = Order::query()->whereKey($fallbackResponse->json('order.id'))->firstOrFail();

        $manualFallbackAudit = OrderAuditLog::query()
            ->where('order_id', $secondPaidOrder->id)
            ->where('action', 'fallback_non_cash_confirmed')
            ->first();
        $this->assertNotNull($manualFallbackAudit);
        $this->assertSame('Transfer BCA', $manualFallbackAudit->metadata['fallback_channel'] ?? null);
        $this->assertSame('Rina', $manualFallbackAudit->cashier_name_snapshot);

        // 5. Switch pending customer QRIS order (MENUNGGU_BAYAR) to Non-Tunai Cadangan ('QRIS Statis') -> 200, DIBAYAR, queue #003
        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        $customerQrisOrder = $orderCreationService->createOrder(
            $meja03,
            [['menu_item_id' => $esTeh->id, 'quantity' => 2]],
            PaymentMethod::QrisMidtrans,
            'Pelanggan Gangguan QR'
        );

        $this->travel(5)->seconds();
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$customerQrisOrder->id}/fallback-non-cash", [
                'fallback_channel' => 'QRIS Statis',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.queue_number', 3)
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('payment.method', PaymentMethod::ManualNonCash->value)
            ->assertJsonPath('payment.fallback_channel', 'QRIS Statis')
            ->assertJsonPath('payment.status', PaymentStatus::Paid->value);

        $switchAudit = OrderAuditLog::query()
            ->where('order_id', $customerQrisOrder->id)
            ->where('action', 'fallback_non_cash_confirmed')
            ->first();
        $this->assertNotNull($switchAudit);
        $this->assertSame(OrderStatus::MenungguBayar->value, $switchAudit->metadata['previous_status'] ?? null);
        $this->assertSame(PaymentMethod::QrisMidtrans->value, $switchAudit->metadata['previous_payment_method'] ?? null);
        $this->assertSame('QRIS Statis', $switchAudit->metadata['fallback_channel'] ?? null);
        $this->assertSame($cashier->id, $switchAudit->actor_user_id);

        // Switching an already-paid order must fail with 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$customerQrisOrder->id}/fallback-non-cash", [
                'fallback_channel' => 'EDC',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // Verify oldest-first sorting in GET /kasir and GET /kasir/poll by making #002 older than #001
        $secondPaidOrder->forceFill(['paid_at' => $firstPaidOrder->paid_at->subMinutes(10)])->save();

        // 6. GET /kasir renders Inertia 'Cashier/Dashboard' with activeCashierName & queues
        $this->actingAs($cashier)
            ->get('/kasir')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cashier/Dashboard')
                ->where('activeCashierName', 'Rina')
                ->has('dutyHistory', 1)
                ->has('tables', 2)
                ->has('categories', 1)
                ->has('menuItems', 2)
                ->has('queues.paidReady', 3)
                ->where('queues.paidReady.0.id', $secondPaidOrder->id)
                ->where('queues.paidReady.1.id', $firstPaidOrder->id)
                ->where('queues.paidReady.2.id', $customerQrisOrder->id)
                ->has('queues.awaitingQris', 1)
                ->has('serverNow')
                ->missing('store.midtrans_server_key')
                ->missing('store.midtrans_client_key')
            );

        // 7. GET /kasir/poll returns JSON with Cache-Control: no-store, private and oldest-first paidReady
        $pollResponse = $this->actingAs($cashier)
            ->getJson('/kasir/poll')
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Rina')
            ->assertJsonPath('queues.paidReady.0.id', $secondPaidOrder->id)
            ->assertJsonPath('queues.paidReady.1.id', $firstPaidOrder->id)
            ->assertJsonPath('queues.paidReady.2.id', $customerQrisOrder->id)
            ->assertJsonStructure([
                'active_cashier_name',
                'queues' => ['paidReady', 'cooking', 'awaitingCash', 'awaitingQris', 'completedToday'],
                'server_now',
            ]);

        $cacheControl = (string) $pollResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    public function test_cashier_endpoints_support_redirects_and_filter_completed_today(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();
        $category = MenuCategory::create([
            'name' => 'Minuman',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $item = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Kopi Susu',
            'harga' => 15000,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Form redirects with flash success
        $this->actingAs($cashier)
            ->from('/kasir')
            ->post('/kasir/duty-name', ['cashier_name' => 'Sari'])
            ->assertRedirect('/kasir')
            ->assertSessionHas('success');

        // Validation guards on StoreManualOrderRequest
        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $table->id,
                'payment_method' => PaymentMethod::Cash->value,
                'items' => [['menu_item_id' => $item->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cash_received');

        $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $table->id,
                'payment_method' => PaymentMethod::ManualNonCash->value,
                'items' => [['menu_item_id' => $item->id, 'quantity' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fallback_channel');

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        $qrisOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $item->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans
        );

        // Cannot confirm-cash on MENUNGGU_BAYAR QRIS order
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$qrisOrder->id}/confirm-cash", ['cash_received' => 15000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        $cashOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $item->id, 'quantity' => 1]],
            PaymentMethod::Cash
        );

        $this->actingAs($cashier)
            ->from('/kasir')
            ->post("/kasir/orders/{$cashOrder->id}/confirm-cash", ['cash_received' => 20000])
            ->assertRedirect('/kasir')
            ->assertSessionHas('success');

        $this->actingAs($cashier)
            ->from('/kasir')
            ->post("/kasir/orders/{$qrisOrder->id}/fallback-non-cash", ['fallback_channel' => 'EDC'])
            ->assertRedirect('/kasir')
            ->assertSessionHas('success');

        $this->actingAs($cashier)
            ->from('/kasir')
            ->post('/kasir/manual-orders', [
                'dining_table_id' => $table->id,
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => 15000,
                'items' => [['menu_item_id' => $item->id, 'quantity' => 1]],
            ])
            ->assertRedirect('/kasir')
            ->assertSessionHas('success');

        // Completed today filter includes today's SELESAI_DIANTAR and excludes yesterday's
        $completedToday = Order::create([
            'order_code' => 'ASF-DONE-TODAY',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::Takeaway,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::SelesaiDiantar,
            'queue_date' => now()->toDateString(),
            'queue_number' => 99,
            'total_amount' => 15000,
            'cashier_name_snapshot' => 'Sari',
            'paid_at' => now()->subMinutes(20),
            'served_at' => now()->subMinutes(5),
        ]);

        Order::create([
            'order_code' => 'ASF-DONE-YESTERDAY',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::Takeaway,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::SelesaiDiantar,
            'queue_date' => now()->subDay()->toDateString(),
            'queue_number' => 98,
            'total_amount' => 15000,
            'cashier_name_snapshot' => 'Sari',
            'paid_at' => now()->subDay(),
            'served_at' => now()->subDay(),
        ]);

        $this->actingAs($cashier)
            ->getJson('/kasir/poll')
            ->assertOk()
            ->assertJsonCount(1, 'queues.completedToday')
            ->assertJsonPath('queues.completedToday.0.id', $completedToday->id);
    }
}
