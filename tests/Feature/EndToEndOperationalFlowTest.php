<?php

namespace Tests\Feature;

use App\Enums\ExpenseSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\CashierClosing;
use App\Models\CashierDutyLog;
use App\Models\DailyQueueCounter;
use App\Models\DiningTable;
use App\Models\ExpenseCategory;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EndToEndOperationalFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_operational_day_end_to_end_from_qr_ordering_to_owner_profit_and_exports(): void
    {
        $dayStart = CarbonImmutable::create(2026, 11, 27, 9, 50, 0, 'Asia/Jakarta');
        $this->travelTo($dayStart);
        $this->seed();

        // Setup Awal (09:50 WIB): User, meja, kategori/menu, kategori pengeluaran, dan kredensial Midtrans
        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $takeaway = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();

        $meja01 = DiningTable::create([
            'kode_unik' => 'meja-01',
            'nama' => 'Meja 01',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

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

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $foodCategory->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $ayamBakar = MenuItem::create([
            'menu_category_id' => $foodCategory->id,
            'name' => 'Ayam Bakar Madu',
            'harga' => 30000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $esTeh = MenuItem::create([
            'menu_category_id' => $drinkCategory->id,
            'name' => 'Es Teh Manis',
            'harga' => 8000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $bahanBakuCategory = ExpenseCategory::where('name', 'Belanja Bahan Baku')->firstOrFail();
        $operasionalCategory = ExpenseCategory::where('name', 'Operasional / Gas & Listrik')->firstOrFail();

        $midtransServerKey = 'SB-Mid-server-E2E';
        app(SettingsService::class)->updateMany([
            'midtrans_server_key' => $midtransServerKey,
            'midtrans_client_key' => 'SB-Mid-client-E2E',
            'midtrans_is_production' => false,
        ]);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => function (HttpClientRequest $request) {
                $orderId = (string) ($request['transaction_details']['order_id'] ?? 'ASF-E2E');
                $grossAmount = (int) ($request['transaction_details']['gross_amount'] ?? 0);

                return Http::response([
                    'status_code' => '201',
                    'status_message' => 'QRIS transaction is created',
                    'transaction_id' => 'midtrans-tx-'.$orderId,
                    'order_id' => $orderId,
                    'gross_amount' => number_format($grossAmount, 2, '.', ''),
                    'payment_type' => 'qris',
                    'transaction_status' => 'pending',
                    'expiry_time' => now()->timezone('Asia/Jakarta')->addMinutes(15)->format('Y-m-d H:i:s'),
                    'actions' => [
                        [
                            'name' => 'generate-qr-code',
                            'method' => 'GET',
                            'url' => 'https://api.sandbox.midtrans.com/v2/qris/'.$orderId.'/qr-code',
                        ],
                    ],
                    'qr_string' => '00020101021226680016ID.CO.GOPAY.WWW01189360091430000000000215',
                ], 200);
            },
        ]);

        // =========================================================================
        // Langkah 1 (10:15 WIB): Pelanggan A scan QR Meja 01 & bayar QRIS Midtrans (#001)
        // =========================================================================
        $this->travelTo($dayStart->setTime(10, 15, 0));
        $this->app['auth']->forgetGuards();

        $this->get('/order/meja/meja-01')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Menu')
                ->where('table.kode_unik', 'meja-01')
                ->where('table.tipe', 'dine_in')
                ->has('menuItems', 3)
            );

        $checkoutAResponse = $this->post('/order/checkout', [
            'table_code' => 'meja-01',
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'customer_name' => 'Andi',
            'items' => [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 2, 'notes' => 'tidak pedas'],
                ['menu_item_id' => $esTeh->id, 'quantity' => 1],
            ],
        ]);

        $order1 = Order::query()->with(['latestPayment', 'items'])->latest('id')->firstOrFail();
        $checkoutAResponse->assertRedirect(route('customer.order.status', ['token' => $order1->public_token], false));

        $this->assertSame(OrderStatus::MenungguBayar, $order1->status);
        $this->assertNull($order1->queue_number);
        $this->assertSame(58000, $order1->total_amount);
        $this->assertGreaterThanOrEqual(32, strlen($order1->public_token));
        $this->assertNotEmpty($order1->latestPayment?->qr_url);
        $this->assertNotEmpty($order1->latestPayment?->qr_string);

        $grossAmountA = '58000.00';
        $signatureA = hash('sha512', $order1->order_code.'200'.$grossAmountA.$midtransServerKey);
        $webhookPayloadA = [
            'order_id' => $order1->order_code,
            'status_code' => '200',
            'gross_amount' => $grossAmountA,
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'midtrans-tx-'.$order1->order_code,
            'signature_key' => $signatureA,
        ];

        $this->postJson('/webhooks/midtrans', $webhookPayloadA)->assertOk();

        $order1->refresh();
        $this->assertSame(OrderStatus::Dibayar, $order1->status);
        $this->assertSame(1, $order1->queue_number);
        $this->assertSame(PaymentStatus::Paid, $order1->latestPayment?->status);

        // Idempotent duplicate webhook does not issue a second queue number
        $this->postJson('/webhooks/midtrans', $webhookPayloadA)->assertOk();
        $order1->refresh();
        $this->assertSame(1, $order1->queue_number);
        $this->assertSame(1, DailyQueueCounter::query()->findOrFail('2026-11-27')->last_number);

        // =========================================================================
        // Langkah 2 & 3 (10:18-10:58 WIB, kronologis maju):
        // Rina buka shift -> cetak #001 & kunci 409 -> Pelanggan B pesan Takeaway (#002) ->
        // #001 diantar (15 mnt) -> Rina konfirmasi tunai #002 -> ganti jaga Rina -> Sari ->
        // cetak ulang #001 (Sari) -> cetak #002 -> refund parsial #002 + koreksi ->
        // #002 diantar (20 mnt) -> menu habis + RBAC 403 -> Kas Keluar Laci
        // =========================================================================
        $this->travelTo($dayStart->setTime(10, 18, 0));
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Rina');

        // 10:20 WIB: Cetak dapur #001 & uji kunci anti-duplikat 409
        $this->travelTo($dayStart->setTime(10, 20, 0));
        $printOrder1Response = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order1->id}/print-kitchen")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);

        $preview1 = (string) $printOrder1Response->json('preview_text');
        $this->assertStringContainsString('ANTRIAN #001', $preview1);
        $this->assertStringContainsString('MEJA 01', $preview1);
        $this->assertThermalLinesWithin32Columns($preview1);

        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order1->id}/print-kitchen")
            ->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_PRINTED')
            ->assertJsonPath('suggest_reprint', true);

        // 10:25 WIB: Pelanggan B scan QR Takeaway & checkout tunai (#002)
        $this->travelTo($dayStart->setTime(10, 25, 0));
        $this->app['auth']->forgetGuards();

        $this->get('/order/takeaway')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/Menu')
                ->where('table.id', $takeaway->id)
                ->where('table.kode_unik', 'takeaway')
                ->where('table.tipe', 'takeaway')
            );

        $checkoutBResponse = $this->post('/order/checkout', [
            'table_code' => 'takeaway',
            'payment_method' => PaymentMethod::Cash->value,
            'customer_name' => 'Budi',
            'items' => [
                ['menu_item_id' => $ayamBakar->id, 'quantity' => 2],
                ['menu_item_id' => $esTeh->id, 'quantity' => 1],
            ],
        ]);

        $order2 = Order::query()->with(['latestPayment', 'items'])->latest('id')->firstOrFail();
        $checkoutBResponse->assertRedirect(route('customer.order.status', ['token' => $order2->public_token], false));
        $this->assertSame(OrderStatus::MenungguTunai, $order2->status);
        $this->assertNull($order2->queue_number);
        $this->assertSame(68000, $order2->total_amount);

        // 10:30 WIB (15 menit sejak #001 lunas 10:15): Tandai #001 diantar & pelanggan konfirmasi diterima
        $this->travelTo($dayStart->setTime(10, 30, 0));
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order1->id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        $this->app['auth']->forgetGuards();
        $this->postJson("/pesanan/{$order1->public_token}/confirm-received")
            ->assertOk();
        $this->assertNotNull($order1->fresh()->customer_confirmed_at);

        // 10:35 WIB: Kasir jaga "Rina" konfirmasi tunai 100000 untuk #002
        $this->travelTo($dayStart->setTime(10, 35, 0));
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order2->id}/confirm-cash", ['cash_received' => 100000])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.queue_number', 2)
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('payment.change_amount', 32000);

        $order2->refresh();
        $this->assertSame(OrderStatus::Dibayar, $order2->status);
        $this->assertSame(2, $order2->queue_number);
        $this->assertSame('Rina', $order2->cashier_name_snapshot);
        $this->assertSame(32000, $order2->latestPayment?->change_amount);

        // 10:37 WIB: Ganti nama jaga "Rina" -> "Sari" tanpa logout
        $this->travelTo($dayStart->setTime(10, 37, 0));
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Sari'])
            ->assertOk()
            ->assertJsonPath('active_cashier_name', 'Sari');
        $this->assertAuthenticatedAs($cashier);

        $rinaDutyLog = CashierDutyLog::query()
            ->where('user_id', $cashier->id)
            ->where('cashier_name', 'Rina')
            ->firstOrFail();
        $sariDutyLog = CashierDutyLog::query()
            ->where('user_id', $cashier->id)
            ->where('cashier_name', 'Sari')
            ->firstOrFail();
        $this->assertNotNull($rinaDutyLog->ended_at);
        $this->assertNull($sariDutyLog->ended_at);

        $this->assertDatabaseHas('order_audit_logs', [
            'action' => 'cashier_duty_switched',
            'actor_user_id' => $cashier->id,
            'cashier_name_snapshot' => 'Sari',
        ]);

        // 10:38 WIB: Cetak ulang #001 atas nama "Sari"
        $this->travelTo($dayStart->setTime(10, 38, 0));
        $reprintResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order1->id}/reprint-kitchen")
            ->assertOk();

        $reprintPreview = (string) $reprintResponse->json('preview_text');
        $this->assertStringContainsString('[CETAK ULANG]', $reprintPreview);
        $this->assertThermalLinesWithin32Columns($reprintPreview);

        $this->assertDatabaseHas('order_audit_logs', [
            'order_id' => $order1->id,
            'action' => 'kitchen_ticket_reprinted',
            'cashier_name_snapshot' => 'Sari',
        ]);

        // 10:40 WIB: Cetak dapur #002
        $this->travelTo($dayStart->setTime(10, 40, 0));
        $printOrder2Response = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order2->id}/print-kitchen")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);
        $this->assertThermalLinesWithin32Columns((string) $printOrder2Response->json('preview_text'));

        // 10:45 WIB: Batal sebagian 1x Ayam Bakar Madu (30000) via cash_drawer saat #002 berstatus DICETAK_DAPUR
        $this->travelTo($dayStart->setTime(10, 45, 0));
        $order2->load('items');
        $ayamOrderItem = $order2->items->firstWhere('menu_item_id', $ayamBakar->id);
        $this->assertNotNull($ayamOrderItem);

        $refundResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order2->id}/refund", [
                'items' => [
                    ['order_item_id' => $ayamOrderItem->id, 'quantity' => 1],
                ],
                'refund_method' => 'cash_drawer',
                'reason' => 'Stok ayam bakar tersisa 1',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value)
            ->assertJsonPath('order.refunded_amount', 30000)
            ->assertJsonPath('order.net_amount', 38000)
            ->assertJsonPath('refund.refund_amount', 30000)
            ->assertJsonPath('refund.items.0.cancelled_quantity', 1);

        $correctionPreview = (string) $refundResponse->json('kitchen_correction.preview_text');
        $this->assertStringContainsString('[KOREKSI / BATAL ITEM]', $correctionPreview);
        $this->assertThermalLinesWithin32Columns($correctionPreview);
        $this->assertSame(1, $ayamOrderItem->fresh()->cancelled_quantity);

        $this->assertDatabaseHas('order_audit_logs', [
            'order_id' => $order2->id,
            'action' => 'order_refunded_partial',
            'cashier_name_snapshot' => 'Sari',
        ]);

        // Cek endpoint publik pelanggan #002 tidak membocorkan cashier_name_snapshot
        $this->app['auth']->forgetGuards();
        $this->getJson("/pesanan/{$order2->public_token}/status")
            ->assertOk()
            ->assertJsonPath('order.net_amount', 38000)
            ->assertJsonPath('order.refunds.0.refund_amount', 30000)
            ->assertJsonMissingPath('order.refunds.0.cashier_name_snapshot')
            ->assertJsonMissingPath('order.cashier_name_snapshot');

        // 10:55 WIB (20 menit sejak #002 lunas 10:35): Tandai #002 diantar
        $this->travelTo($dayStart->setTime(10, 55, 0));
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order2->id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        // 10:56 WIB: Tandai Ayam Bakar Madu habis + cek penolakan checkout 422 + cek kasir edit harga 403
        $this->travelTo($dayStart->setTime(10, 56, 0));
        $this->actingAs($cashier)
            ->patchJson("/kasir/menus/{$ayamBakar->id}/toggle-availability")
            ->assertOk()
            ->assertJsonPath('menu_item.is_available', false);

        $this->app['auth']->forgetGuards();
        $this->postJson('/order/checkout', [
            'table_code' => 'meja-01',
            'payment_method' => PaymentMethod::Cash->value,
            'items' => [
                ['menu_item_id' => $ayamBakar->id, 'quantity' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->actingAs($cashier)
            ->putJson("/owner/menus/{$ayamBakar->id}", [
                'menu_category_id' => $foodCategory->id,
                'name' => 'Ayam Bakar Madu',
                'harga' => 99999,
            ])
            ->assertForbidden();

        // 10:58 WIB: Kasir catat Kas Keluar Laci Rp 18.000
        $this->travelTo($dayStart->setTime(10, 58, 0));
        $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $bahanBakuCategory->id,
                'amount' => 18000,
                'description' => 'Beli es batu & plastik bungkus',
            ])
            ->assertCreated()
            ->assertJsonPath('expense.source', ExpenseSource::CashierDrawer->value)
            ->assertJsonPath('expense.cashier_name_snapshot', 'Sari');

        // =========================================================================
        // Langkah 4 (11:00-11:40 WIB): Order QRIS kedaluwarsa, Pesanan Manual
        // Fallback Non-Tunai Cadangan (#003), & Cron orders:expire-unpaid
        // =========================================================================
        $this->travelTo($dayStart->setTime(11, 0, 0));
        $this->app['auth']->forgetGuards();

        $this->post('/order/checkout', [
            'table_code' => 'meja-01',
            'payment_method' => PaymentMethod::QrisMidtrans->value,
            'customer_name' => 'Dedi',
            'items' => [
                ['menu_item_id' => $esTeh->id, 'quantity' => 1],
            ],
        ])->assertRedirect();

        $expiredCandidate = Order::query()->with('latestPayment')->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::MenungguBayar, $expiredCandidate->status);
        $this->assertNull($expiredCandidate->queue_number);

        // 11:10 WIB: Kasir buat pesanan manual #003 via fallback Non-Tunai Cadangan
        $this->travelTo($dayStart->setTime(11, 10, 0));
        $manualResponse = $this->actingAs($cashier)
            ->postJson('/kasir/manual-orders', [
                'dining_table_id' => $meja01->id,
                'payment_method' => PaymentMethod::ManualNonCash->value,
                'fallback_channel' => 'EDC BCA',
                'customer_name' => 'Pelanggan C',
                'items' => [
                    ['menu_item_id' => $nasiGoreng->id, 'quantity' => 1],
                    ['menu_item_id' => $esTeh->id, 'quantity' => 1],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.queue_number', 3)
            ->assertJsonPath('order.total_amount', 33000)
            ->assertJsonPath('payment.method', PaymentMethod::ManualNonCash->value)
            ->assertJsonPath('payment.fallback_channel', 'EDC BCA');

        $order3Id = (int) $manualResponse->json('order.id');
        $this->assertDatabaseHas('order_audit_logs', [
            'order_id' => $order3Id,
            'action' => 'fallback_non_cash_confirmed',
            'cashier_name_snapshot' => 'Sari',
        ]);

        // Cetak #003 -> DICETAK_DAPUR
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order3Id}/print-kitchen")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);

        // 11:35 WIB (25 menit sejak 11:10): Tandai #003 diantar -> SELESAI_DIANTAR
        $this->travelTo($dayStart->setTime(11, 35, 0));
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order3Id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        // 11:40 WIB: Jalankan scheduler command orders:expire-unpaid
        $this->travelTo($dayStart->setTime(11, 40, 0));
        $exitCode = Artisan::call('orders:expire-unpaid');
        $this->assertSame(0, $exitCode);

        $expiredCandidate->refresh();
        $this->assertSame(OrderStatus::Kedaluwarsa, $expiredCandidate->status);
        $this->assertNull($expiredCandidate->queue_number);
        $this->assertSame(PaymentStatus::Expired, $expiredCandidate->latestPayment?->status);

        // =========================================================================
        // Langkah 5 (21:55-21:58 WIB): Tutup Kasir Harian & Pembukuan/Ekspor Owner
        // =========================================================================
        $this->travelTo($dayStart->setTime(21, 55, 0));
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 50000,
                'actual_cash_counted' => 70000,
                'notes' => 'Tutup kasir malam tanpa selisih',
            ])
            ->assertCreated()
            ->assertJsonPath('closing.expected_cash_total', 70000)
            ->assertJsonPath('closing.difference_amount', 0);

        $closing = CashierClosing::query()->where('closing_date', '2026-11-27')->firstOrFail();
        $this->assertSame(50000, $closing->opening_cash);
        $this->assertSame(68000, $closing->expected_cash_sales);
        $this->assertSame(58000, $closing->expected_qris_midtrans_total);
        $this->assertSame(33000, $closing->expected_manual_non_cash_total);
        $this->assertSame(30000, $closing->total_cash_drawer_refunds);
        $this->assertSame(18000, $closing->total_cash_drawer_expenses);
        $this->assertSame(70000, $closing->expected_cash_total);
        $this->assertSame(70000, $closing->actual_cash_counted);
        $this->assertSame(0, $closing->difference_amount);
        $this->assertSame('Sari', $closing->cashier_name_snapshot);

        // Tutup kasir kedua di tanggal sama ditolak 422
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 50000,
                'actual_cash_counted' => 70000,
            ])
            ->assertStatus(422);

        // 21:58 WIB: Owner catat pengeluaran langsung, cek dashboard, audit log, & ekspor CSV
        $this->travelTo($dayStart->setTime(21, 58, 0));
        $this->actingAs($owner)
            ->postJson('/owner/expenses', [
                'expense_category_id' => $operasionalCategory->id,
                'amount' => 40000,
                'description' => 'Bayar listrik warung',
                'expense_date' => '2026-11-27',
            ])
            ->assertCreated()
            ->assertJsonPath('expense.source', ExpenseSource::OwnerDirect->value);

        $this->assertDatabaseHas('expenses', [
            'expense_date' => '2026-11-27',
            'source' => ExpenseSource::OwnerDirect->value,
            'amount' => 40000,
            'description' => 'Bayar listrik warung',
        ]);

        $this->actingAs($owner)
            ->get('/owner/dashboard?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Dashboard')
                ->where('summary.gross_revenue', 159000)
                ->where('summary.total_refunds', 30000)
                ->where('summary.cash_drawer_refunds', 30000)
                ->where('summary.net_revenue', 129000)
                ->where('summary.cashier_drawer_expenses', 18000)
                ->where('summary.owner_direct_expenses', 40000)
                ->where('summary.total_expenses', 58000)
                ->where('summary.estimated_profit', 71000)
                ->where('summary.completed_orders_count', 3)
                ->where('summary.average_delivery_minutes', fn ($val) => (float) $val === 20.0)
            );

        $this->actingAs($owner)
            ->get('/owner/audit-logs?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('Owner/AuditLogs');
                $actions = array_column($page->toArray()['props']['logs'], 'action');

                foreach ([
                    'cashier_duty_started',
                    'cashier_duty_switched',
                    'kitchen_ticket_reprinted',
                    'order_refunded_partial',
                    'fallback_non_cash_confirmed',
                    'cashier_day_closed',
                ] as $expectedAction) {
                    $this->assertContains($expectedAction, $actions);
                }
            });

        $order3Code = Order::query()->findOrFail($order3Id)->order_code;

        $incomeCsv = $this->assertCsvDownloadOk($owner, 'income', '2026-11-27');
        $this->assertStringContainsString($order1->order_code, $incomeCsv);
        $this->assertStringContainsString($order2->order_code, $incomeCsv);
        $this->assertStringContainsString($order3Code, $incomeCsv);

        $expensesCsv = $this->assertCsvDownloadOk($owner, 'expenses', '2026-11-27');
        $this->assertStringContainsString('Beli es batu & plastik bungkus', $expensesCsv);
        $this->assertStringContainsString('Bayar listrik warung', $expensesCsv);

        $refundsCsv = $this->assertCsvDownloadOk($owner, 'refunds', '2026-11-27');
        $this->assertStringContainsString('Stok ayam bakar tersisa 1', $refundsCsv);
        $this->assertStringContainsString('30000', $refundsCsv);

        $closingsCsv = $this->assertCsvDownloadOk($owner, 'closings', '2026-11-27');
        $this->assertStringContainsString('Sari', $closingsCsv);
        $this->assertStringContainsString('70000', $closingsCsv);
    }

    private function assertThermalLinesWithin32Columns(string $previewText): void
    {
        foreach (explode("\n", $previewText) as $line) {
            $this->assertLessThanOrEqual(
                32,
                strlen($line),
                "Baris thermal melebihi 32 karakter: '{$line}'"
            );
        }
    }

    private function assertCsvDownloadOk(User $owner, string $type, string $date): string
    {
        $response = $this->actingAs($owner)
            ->get("/owner/exports?type={$type}&from={$date}&to={$date}");

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        return $content;
    }
}
