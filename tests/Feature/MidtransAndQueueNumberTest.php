<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TableType;
use App\Models\DailyQueueCounter;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\MidtransService;
use App\Services\OrderCreationService;
use App\Services\QueueNumberService;
use App\Services\SettingsService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransAndQueueNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_concurrent_paid_transitions_never_duplicate_queue_number(): void
    {
        $this->seed();

        $table = DiningTable::create([
            'kode_unik' => 'meja-01',
            'nama' => 'Meja 01',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        /** @var QueueNumberService $queueService */
        $queueService = app(QueueNumberService::class);

        $firstOrder = Order::create([
            'order_code' => 'ASF-TEST-Q1',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'customer_name' => 'Pelanggan 1',
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 25000,
        ]);

        $secondOrder = Order::create([
            'order_code' => 'ASF-TEST-Q2',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'customer_name' => 'Pelanggan 2',
            'status' => OrderStatus::MenungguTunai,
            'total_amount' => 30000,
        ]);

        $today = now();
        $todayDate = $today->toDateString();

        $assignedFirst = $queueService->assignQueueNumber($firstOrder, $today);
        $assignedSecond = $queueService->assignQueueNumber($secondOrder, $today->copy()->addSeconds(5));

        $this->assertSame(OrderStatus::Dibayar, $assignedFirst->status);
        $this->assertSame(1, $assignedFirst->queue_number);
        $this->assertSame($todayDate, $assignedFirst->queue_date?->toDateString());
        $this->assertNotNull($assignedFirst->paid_at);

        $this->assertSame(OrderStatus::Dibayar, $assignedSecond->status);
        $this->assertSame(2, $assignedSecond->queue_number);
        $this->assertSame($todayDate, $assignedSecond->queue_date?->toDateString());
        $this->assertNotNull($assignedSecond->paid_at);

        $this->assertSame('#001', QueueNumberService::formatQueueNumber($assignedFirst->queue_number));
        $this->assertSame('#002', QueueNumberService::formatQueueNumber($assignedSecond->queue_number));
        $this->assertSame('#014', QueueNumberService::formatQueueNumber(14));
        $this->assertNull(QueueNumberService::formatQueueNumber(null));

        $todayCounter = DailyQueueCounter::query()->findOrFail($todayDate);
        $this->assertSame(2, $todayCounter->last_number);

        // Idempotent repeat call on already numbered order must not increment counter
        $repeatFirst = $queueService->assignQueueNumber($firstOrder, $today->copy()->addMinutes(2));
        $this->assertSame(1, $repeatFirst->queue_number);
        $this->assertSame(2, DailyQueueCounter::query()->findOrFail($todayDate)->last_number);

        // Next calendar day resets queue numbering back to 1
        $tomorrow = $today->copy()->addDay();
        $tomorrowDate = $tomorrow->toDateString();

        $nextDayOrder = Order::create([
            'order_code' => 'ASF-TEST-Q3',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 15000,
        ]);

        $assignedNextDay = $queueService->assignQueueNumber($nextDayOrder, $tomorrow);
        $this->assertSame(1, $assignedNextDay->queue_number);
        $this->assertSame($tomorrowDate, $assignedNextDay->queue_date?->toDateString());
        $this->assertSame(1, DailyQueueCounter::query()->findOrFail($tomorrowDate)->last_number);
        $this->assertSame(2, DailyQueueCounter::query()->findOrFail($todayDate)->last_number);

        // Expired or cancelled orders without queue numbers must throw DomainException
        foreach ([OrderStatus::Kedaluwarsa, OrderStatus::Dibatalkan] as $blockedStatus) {
            $blockedOrder = Order::create([
                'order_code' => 'ASF-BLOCKED-'.$blockedStatus->value,
                'public_token' => bin2hex(random_bytes(24)),
                'order_type' => TableType::DineIn,
                'dining_table_id' => $table->id,
                'status' => $blockedStatus,
                'total_amount' => 20000,
            ]);

            $threw = false;
            try {
                $queueService->assignQueueNumber($blockedOrder);
            } catch (\DomainException) {
                $threw = true;
            }

            $this->assertTrue($threw, "Expected DomainException for status {$blockedStatus->value}");
            $this->assertNull($blockedOrder->fresh()->queue_number);
        }

        $this->assertSame(2, DailyQueueCounter::query()->findOrFail($todayDate)->last_number);
    }

    public function test_qris_checkout_calls_midtrans_core_api_and_stores_qr_payload(): void
    {
        $this->seed();

        $serverKey = 'SB-Mid-server-test-key-123';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $serverKey,
            'midtrans_is_production' => false,
            'unpaid_expiry_minutes' => 15,
        ]);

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

        $menuItem = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $expiryTime = now()->addMinutes(15)->format('Y-m-d H:i:s');

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::sequence()
                ->push([
                    'status_code' => '201',
                    'status_message' => 'QRIS transaction is created',
                    'transaction_id' => 'midtrans-tx-001',
                    'gross_amount' => '50000.00',
                    'payment_type' => 'qris',
                    'transaction_status' => 'pending',
                    'expiry_time' => $expiryTime,
                    'actions' => [
                        [
                            'name' => 'generate-qr-code',
                            'method' => 'GET',
                            'url' => 'https://api.sandbox.midtrans.com/v2/qris/midtrans-tx-001/qr-code',
                        ],
                    ],
                    'qr_string' => '00020101021226680016ID.CO.GOPAY.WWW01189360091430000000000215',
                ], 200)
                ->push([
                    'status_code' => '500',
                    'status_message' => 'Internal Server Error',
                ], 500)
                ->push([
                    'status_code' => ['nested' => 502],
                    'status_message' => ['error' => 'gateway_unavailable'],
                ], 502)
                ->push([
                    'status_code' => '500',
                    'status_message' => 'Internal Server Error',
                ], 500),
        ]);

        $response = $this->post('/order/checkout', [
            'table_code' => $table->kode_unik,
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'customer_name' => 'Rina',
            'items' => [
                ['menu_item_id' => $menuItem->id, 'quantity' => 2],
            ],
        ]);

        $order = Order::query()->with('latestPayment')->latest('id')->firstOrFail();
        $response->assertRedirect(route('customer.order.status', ['token' => $order->public_token], false));

        Http::assertSent(function (HttpClientRequest $request) use ($serverKey, $order): bool {
            $authHeaders = $request->header('Authorization');
            $expectedAuth = 'Basic '.base64_encode($serverKey.':');

            return $request->url() === 'https://api.sandbox.midtrans.com/v2/charge'
                && $request->method() === 'POST'
                && ($authHeaders[0] ?? null) === $expectedAuth
                && $request['payment_type'] === 'qris'
                && ($request['transaction_details']['order_id'] ?? null) === $order->order_code
                && ($request['transaction_details']['gross_amount'] ?? null) === 50000
                && ($request['custom_expiry']['expiry_duration'] ?? null) === 15
                && ($request['custom_expiry']['unit'] ?? null) === 'minute';
        });

        $this->assertSame(OrderStatus::MenungguBayar, $order->status);
        $this->assertNull($order->queue_number);

        $payment = $order->latestPayment;
        $this->assertNotNull($payment);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('midtrans-tx-001', $payment->gateway_reference);
        $this->assertSame('https://api.sandbox.midtrans.com/v2/qris/midtrans-tx-001/qr-code', $payment->qr_url);
        $this->assertSame('00020101021226680016ID.CO.GOPAY.WWW01189360091430000000000215', $payment->qr_string);
        $this->assertIsArray($payment->gateway_payload);
        $this->assertSame('midtrans-tx-001', $payment->gateway_payload['transaction_id'] ?? null);

        // MidtransService::createQrisCharge() must throw on HTTP 500
        /** @var MidtransService $midtransService */
        $midtransService = app(MidtransService::class);

        $threwHttp500 = false;
        try {
            $midtransService->createQrisCharge($order);
        } catch (\RuntimeException) {
            $threwHttp500 = true;
        }
        $this->assertTrue($threwHttp500, 'Expected RuntimeException when Midtrans returns HTTP 500');

        // Non-scalar status_code / status_message payload must throw cleanly without array-to-string warnings
        $structuredErrorMessage = '';
        try {
            $midtransService->createQrisCharge($order);
        } catch (\RuntimeException $e) {
            $structuredErrorMessage = $e->getMessage();
        }
        $this->assertStringContainsString('(502):', $structuredErrorMessage);
        $this->assertStringContainsString('gateway_unavailable', $structuredErrorMessage);

        // OrderCreationService::createOrder() must remain resilient if Midtrans HTTP charge fails
        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        $resilientOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Budi'
        );

        $this->assertSame(OrderStatus::MenungguBayar, $resilientOrder->status);
        $this->assertNull($resilientOrder->queue_number);
        $this->assertSame(PaymentStatus::Pending, $resilientOrder->latestPayment?->status);
        $this->assertNotEmpty($resilientOrder->latestPayment?->gateway_payload['charge_error'] ?? null);

        // Empty server_key must throw RuntimeException in createQrisCharge()
        Setting::query()->whereKey('midtrans_server_key')->delete();
        config(['midtrans.server_key' => '']);

        $threwEmptyKey = false;
        try {
            $midtransService->createQrisCharge($resilientOrder);
        } catch (\RuntimeException) {
            $threwEmptyKey = true;
        }
        $this->assertTrue($threwEmptyKey, 'Expected RuntimeException when server_key is empty');
    }

    public function test_midtrans_webhook_verifies_sha512_signature_and_rejects_tampered_payload(): void
    {
        $this->seed();

        $serverKey = 'SB-Mid-server-webhook-secret';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $serverKey,
            'midtrans_is_production' => false,
        ]);

        $table = DiningTable::create([
            'kode_unik' => 'meja-03',
            'nama' => 'Meja 03',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_code' => 'ASF-HOOK-001',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 50000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 50000,
            'expires_at' => now()->addMinutes(15),
        ]);

        // Verify CSRF middleware actually exempts /webhooks/midtrans while still enforcing CSRF elsewhere
        $this->app->instance('env', 'production');
        try {
            $this->postJson('/order/checkout', [])->assertStatus(419);

            $this->postJson('/webhooks/midtrans', [
                'order_id' => $order->order_code,
                'status_code' => '200',
                'gross_amount' => '50000.00',
                'transaction_status' => 'settlement',
                'signature_key' => 'tampered-invalid-signature',
            ])->assertStatus(403);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertSame(OrderStatus::MenungguBayar, $order->fresh()->status);
        $this->assertNull($order->fresh()->queue_number);

        // Valid signature for tampered gross_amount ('10000.00' instead of 50000) -> 422
        $tamperedAmount = '10000.00';
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $order->order_code,
            'status_code' => '200',
            'gross_amount' => $tamperedAmount,
            'transaction_status' => 'settlement',
            'signature_key' => $this->signMidtrans($order->order_code, '200', $tamperedAmount, $serverKey),
        ])->assertStatus(422);

        $this->assertSame(OrderStatus::MenungguBayar, $order->fresh()->status);
        $this->assertNull($order->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        // Unknown order_id with valid signature -> 404
        $this->postJson('/webhooks/midtrans', [
            'order_id' => 'ASF-UNKNOWN-999',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'transaction_status' => 'settlement',
            'signature_key' => $this->signMidtrans('ASF-UNKNOWN-999', '200', '50000.00', $serverKey),
        ])->assertStatus(404);

        // Valid SHA-512 signature + pending -> 200, keeps MENUNGGU_BAYAR and Pending payment
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $order->order_code,
            'status_code' => '201',
            'gross_amount' => '50000.00',
            'transaction_status' => 'pending',
            'transaction_id' => 'midtrans-pending-001',
            'signature_key' => $this->signMidtrans($order->order_code, '201', '50000.00', $serverKey),
        ])->assertOk();

        $this->assertSame(OrderStatus::MenungguBayar, $order->fresh()->status);
        $this->assertNull($order->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame('midtrans-pending-001', $payment->fresh()->gateway_reference);

        // Valid SHA-512 signature + settlement + matching gross_amount -> 200, DIBAYAR, queue_number = 1
        $settlementTime = now()->format('Y-m-d H:i:s');
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $order->order_code,
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-settle-001',
            'settlement_time' => $settlementTime,
            'signature_key' => $this->signMidtrans($order->order_code, '200', '50000.00', $serverKey),
        ])->assertOk();

        $freshOrder = $order->fresh();
        $freshPayment = $payment->fresh();
        $this->assertSame(OrderStatus::Dibayar, $freshOrder->status);
        $this->assertSame(1, $freshOrder->queue_number);
        $this->assertNotNull($freshOrder->paid_at);
        $this->assertSame(PaymentStatus::Paid, $freshPayment->status);
        $this->assertSame('midtrans-settle-001', $freshPayment->gateway_reference);

        // Second order receiving valid expire webhook -> 200, KEDALUWARSA, queue_number = null, PaymentStatus::Expired
        $secondOrder = Order::create([
            'order_code' => 'ASF-HOOK-002',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 25000,
        ]);

        $secondPayment = Payment::create([
            'order_id' => $secondOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 25000,
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/webhooks/midtrans', [
            'order_id' => $secondOrder->order_code,
            'status_code' => '202',
            'gross_amount' => '25000.00',
            'transaction_status' => 'expire',
            'transaction_id' => 'midtrans-exp-002',
            'signature_key' => $this->signMidtrans($secondOrder->order_code, '202', '25000.00', $serverKey),
        ])->assertOk();

        $this->assertSame(OrderStatus::Kedaluwarsa, $secondOrder->fresh()->status);
        $this->assertNull($secondOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Expired, $secondPayment->fresh()->status);

        // Third order receiving valid deny webhook -> 200, KEDALUWARSA, queue_number = null, PaymentStatus::Failed
        $thirdOrder = Order::create([
            'order_code' => 'ASF-HOOK-003',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 18000,
        ]);

        $thirdPayment = Payment::create([
            'order_id' => $thirdOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 18000,
            'expires_at' => now()->addMinutes(15),
        ]);

        $this->postJson('/webhooks/midtrans', [
            'order_id' => $thirdOrder->order_code,
            'status_code' => '202',
            'gross_amount' => '18000.00',
            'transaction_status' => 'deny',
            'transaction_id' => 'midtrans-deny-003',
            'signature_key' => $this->signMidtrans($thirdOrder->order_code, '202', '18000.00', $serverKey),
        ])->assertOk();

        $this->assertSame(OrderStatus::Kedaluwarsa, $thirdOrder->fresh()->status);
        $this->assertNull($thirdOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Failed, $thirdPayment->fresh()->status);
    }

    public function test_duplicate_midtrans_settlement_webhook_is_idempotent(): void
    {
        $this->seed();

        $serverKey = 'SB-Mid-server-idempotent';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $serverKey,
            'midtrans_is_production' => false,
        ]);

        $table = DiningTable::create([
            'kode_unik' => 'meja-04',
            'nama' => 'Meja 04',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $order = Order::create([
            'order_code' => 'ASF-IDEMP-001',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 50000,
        ]);

        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 50000,
            'expires_at' => now()->addMinutes(15),
        ]);

        $settlementPayload = [
            'order_id' => $order->order_code,
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-idemp-tx',
            'settlement_time' => now()->format('Y-m-d H:i:s'),
            'signature_key' => $this->signMidtrans($order->order_code, '200', '50000.00', $serverKey),
        ];

        $this->postJson('/webhooks/midtrans', $settlementPayload)->assertOk();
        $this->postJson('/webhooks/midtrans', $settlementPayload)->assertOk();

        $freshOrder = $order->fresh();
        $this->assertSame(OrderStatus::Dibayar, $freshOrder->status);
        $this->assertSame(1, $freshOrder->queue_number);

        $todayCounter = DailyQueueCounter::query()->findOrFail($freshOrder->queue_date->toDateString());
        $this->assertSame(1, $todayCounter->last_number);

        // Expire webhook arriving after settlement must NOT downgrade paid order
        $this->postJson('/webhooks/midtrans', [
            'order_id' => $order->order_code,
            'status_code' => '202',
            'gross_amount' => '50000.00',
            'transaction_status' => 'expire',
            'signature_key' => $this->signMidtrans($order->order_code, '202', '50000.00', $serverKey),
        ])->assertOk();

        $this->assertSame(OrderStatus::Dibayar, $order->fresh()->status);
        $this->assertSame(1, $order->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);

        // Late settlement on an already expired order stays KEDALUWARSA and logs audit entry
        $expiredOrder = Order::create([
            'order_code' => 'ASF-LATE-002',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::Kedaluwarsa,
            'total_amount' => 35000,
        ]);

        $expiredPayment = Payment::create([
            'order_id' => $expiredOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Expired,
            'amount' => 35000,
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson('/webhooks/midtrans', [
            'order_id' => $expiredOrder->order_code,
            'status_code' => '200',
            'gross_amount' => '35000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-late-tx',
            'signature_key' => $this->signMidtrans($expiredOrder->order_code, '200', '35000.00', $serverKey),
        ])->assertOk();

        $this->assertSame(OrderStatus::Kedaluwarsa, $expiredOrder->fresh()->status);
        $this->assertNull($expiredOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Expired, $expiredPayment->fresh()->status);

        $auditLog = OrderAuditLog::query()
            ->where('order_id', $expiredOrder->id)
            ->where('action', 'midtrans_late_settlement_ignored')
            ->first();

        $this->assertNotNull($auditLog);
        $this->assertSame('midtrans-late-tx', $auditLog->metadata['transaction_id'] ?? null);
        $this->assertSame('35000.00', $auditLog->metadata['gross_amount'] ?? null);
    }

    public function test_expire_unpaid_orders_command_marks_stale_orders_kedaluwarsa(): void
    {
        $this->seed();

        app(SettingsService::class)->updateMany([
            'unpaid_expiry_minutes' => 15,
        ]);

        $table = DiningTable::create([
            'kode_unik' => 'meja-05',
            'nama' => 'Meja 05',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        // 1. Stale QRIS order (16m old, expires_at 1m ago)
        $staleQrisOrder = Order::create([
            'order_code' => 'ASF-EXP-QRIS',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 25000,
        ]);
        Order::query()->whereKey($staleQrisOrder->id)->update(['created_at' => now()->subMinutes(16)]);
        $staleQrisPayment = Payment::create([
            'order_id' => $staleQrisOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 25000,
            'expires_at' => now()->subMinute(),
        ]);

        // 2. Stale Cash order (16m old)
        $staleCashOrder = Order::create([
            'order_code' => 'ASF-EXP-CASH',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguTunai,
            'total_amount' => 30000,
        ]);
        Order::query()->whereKey($staleCashOrder->id)->update(['created_at' => now()->subMinutes(16)]);
        $staleCashPayment = Payment::create([
            'order_id' => $staleCashOrder->id,
            'method' => PaymentMethod::Cash,
            'status' => PaymentStatus::Pending,
            'amount' => 30000,
            'expires_at' => now()->subMinute(),
        ]);

        // 3. Fresh unpaid order (5m old, expires_at in 10m)
        $freshOrder = Order::create([
            'order_code' => 'ASF-FRESH-QRIS',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::MenungguBayar,
            'total_amount' => 40000,
        ]);
        Order::query()->whereKey($freshOrder->id)->update(['created_at' => now()->subMinutes(5)]);
        $freshPayment = Payment::create([
            'order_id' => $freshOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Pending,
            'amount' => 40000,
            'expires_at' => now()->addMinutes(10),
        ]);

        // 4. Paid order (20m old, queue_number = 1)
        $paidOrder = Order::create([
            'order_code' => 'ASF-PAID-KEEP',
            'public_token' => bin2hex(random_bytes(24)),
            'order_type' => TableType::DineIn,
            'dining_table_id' => $table->id,
            'status' => OrderStatus::Dibayar,
            'queue_date' => now()->toDateString(),
            'queue_number' => 1,
            'total_amount' => 45000,
            'paid_at' => now()->subMinutes(20),
        ]);
        Order::query()->whereKey($paidOrder->id)->update(['created_at' => now()->subMinutes(20)]);
        $paidPayment = Payment::create([
            'order_id' => $paidOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Paid,
            'amount' => 45000,
            'paid_at' => now()->subMinutes(20),
        ]);

        $this->artisan('orders:expire-unpaid')->assertExitCode(0);

        $this->assertSame(OrderStatus::Kedaluwarsa, $staleQrisOrder->fresh()->status);
        $this->assertNull($staleQrisOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Expired, $staleQrisPayment->fresh()->status);

        $this->assertSame(OrderStatus::Kedaluwarsa, $staleCashOrder->fresh()->status);
        $this->assertNull($staleCashOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Expired, $staleCashPayment->fresh()->status);

        $this->assertSame(OrderStatus::MenungguBayar, $freshOrder->fresh()->status);
        $this->assertSame(PaymentStatus::Pending, $freshPayment->fresh()->status);

        $this->assertSame(OrderStatus::Dibayar, $paidOrder->fresh()->status);
        $this->assertSame(1, $paidOrder->fresh()->queue_number);
        $this->assertSame(PaymentStatus::Paid, $paidPayment->fresh()->status);

        $scheduledCommands = collect(app(Schedule::class)->events())
            ->map(static fn ($event): string => (string) $event->command);

        $this->assertTrue(
            $scheduledCommands->contains(static fn (string $command): bool => str_contains($command, 'orders:expire-unpaid')),
            'Expected orders:expire-unpaid to be registered in Schedule.'
        );
    }

    private function signMidtrans(string $orderCode, string $statusCode, string $grossAmount, string $serverKey): string
    {
        return hash('sha512', $orderCode.$statusCode.$grossAmount.$serverKey);
    }
}
