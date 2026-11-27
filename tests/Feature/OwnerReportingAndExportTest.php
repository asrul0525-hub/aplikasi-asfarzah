<?php

namespace Tests\Feature;

use App\Enums\ExpenseSource;
use App\Enums\OrderStatus;
use App\Enums\OwnerTransferStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\CashierClosing;
use App\Models\CashierDutyLog;
use App\Models\DiningTable;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\User;
use App\Services\KitchenPrintService;
use App\Services\OwnerReportService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OwnerReportingAndExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_report_excludes_duplicate_expenses_and_separates_refund_methods(): void
    {
        $jakartaNow = CarbonImmutable::create(2026, 11, 27, 15, 0, 0, 'Asia/Jakarta');
        $this->travelTo($jakartaNow);
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();
        $category = ExpenseCategory::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $menuCategory = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $menuCategory->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 50000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $ayamBakar = MenuItem::create([
            'menu_category_id' => $menuCategory->id,
            'name' => 'Ayam Bakar',
            'harga' => 40000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $esTeh = MenuItem::create([
            'menu_category_id' => $menuCategory->id,
            'name' => 'Es Teh Manis',
            'harga' => 5000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $paidAt = CarbonImmutable::create(2026, 11, 27, 10, 0, 0, 'Asia/Jakarta');

        // 1) Cash order: 100,000 (10 minutes delivery) + 10,000 cash_drawer refund
        $cashOrder = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-CASH01',
            token: str_repeat('a', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 1,
            status: OrderStatus::SelesaiDiantar,
            totalAmount: 100000,
            refundedAmount: 10000,
            method: PaymentMethod::Cash,
            paidAt: $paidAt,
            servedAt: $paidAt->addMinutes(10),
            cashierName: 'Rina',
            customerName: 'Budi'
        );

        OrderItem::create([
            'order_id' => $cashOrder->id,
            'menu_item_id' => $nasiGoreng->id,
            'menu_name_snapshot' => $nasiGoreng->name,
            'unit_price_snapshot' => 50000,
            'quantity' => 2,
            'cancelled_quantity' => 0,
            'subtotal' => 100000,
        ]);

        $cashRefund = OrderRefund::create([
            'order_id' => $cashOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::CashDrawer,
            'refund_amount' => 10000,
            'reason' => 'Kurang sambal',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => null,
        ]);
        $cashRefund->forceFill([
            'created_at' => $paidAt->addMinutes(30),
            'updated_at' => $paidAt->addMinutes(30),
        ])->save();

        // 2) QRIS order: 80,000 (20 minutes delivery) + earlier expired payment (non-fanout check) + 30,000 owner_transfer refund
        $qrisOrder = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-QRIS01',
            token: str_repeat('b', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 2,
            status: OrderStatus::SelesaiDiantar,
            totalAmount: 80000,
            refundedAmount: 30000,
            method: PaymentMethod::QrisMidtrans,
            paidAt: $paidAt,
            servedAt: $paidAt->addMinutes(20),
            cashierName: 'Rina',
            customerName: 'Siti'
        );

        // Add an expired payment row on the same order to ensure non-fanout refund attribution does not double-count
        Payment::create([
            'order_id' => $qrisOrder->id,
            'method' => PaymentMethod::QrisMidtrans,
            'status' => PaymentStatus::Expired,
            'amount' => 80000,
            'cashier_name_snapshot' => 'Rina',
            'paid_at' => null,
        ]);

        OrderItem::create([
            'order_id' => $qrisOrder->id,
            'menu_item_id' => $ayamBakar->id,
            'menu_name_snapshot' => $ayamBakar->name,
            'unit_price_snapshot' => 40000,
            'quantity' => 2,
            'cancelled_quantity' => 0,
            'subtotal' => 80000,
        ]);

        $ownerTransferRefund = OrderRefund::create([
            'order_id' => $qrisOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::OwnerTransfer,
            'refund_amount' => 30000,
            'reason' => 'Menu habis sebagian',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => OwnerTransferStatus::Pending,
        ]);
        $ownerTransferRefund->forceFill([
            'created_at' => $paidAt->addMinutes(40),
            'updated_at' => $paidAt->addMinutes(40),
        ])->save();

        // 3) Manual non-cash order: 20,000 (30 minutes delivery -> >= 25 min red SLA)
        $manualOrder = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-MAN01',
            token: str_repeat('c', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 3,
            status: OrderStatus::SelesaiDiantar,
            totalAmount: 20000,
            refundedAmount: 0,
            method: PaymentMethod::ManualNonCash,
            paidAt: $paidAt,
            servedAt: $paidAt->addMinutes(30),
            cashierName: 'Sari',
            customerName: 'Andi',
            fallbackChannel: 'EDC BCA'
        );

        OrderItem::create([
            'order_id' => $manualOrder->id,
            'menu_item_id' => $esTeh->id,
            'menu_name_snapshot' => $esTeh->name,
            'unit_price_snapshot' => 5000,
            'quantity' => 4,
            'cancelled_quantity' => 0,
            'subtotal' => 20000,
        ]);

        // Unified expenses on 2026-11-27 (15,000 cashier_drawer + 35,000 owner_direct = 50,000)
        Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Es batu laci kasir',
            'amount' => 15000,
            'cashier_name_snapshot' => 'Rina',
            'created_by_user_id' => $cashier->id,
        ]);

        Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::OwnerDirect,
            'description' => 'Belanja ayam langsung owner',
            'amount' => 35000,
            'cashier_name_snapshot' => null,
            'created_by_user_id' => $owner->id,
        ]);

        // Cashier closing in range
        CashierClosing::create([
            'closing_date' => '2026-11-27',
            'user_id' => $cashier->id,
            'cashier_name_snapshot' => 'Rina',
            'opening_cash' => 100000,
            'expected_cash_sales' => 100000,
            'expected_qris_midtrans_total' => 80000,
            'expected_manual_non_cash_total' => 20000,
            'total_cash_drawer_refunds' => 10000,
            'total_cash_drawer_expenses' => 15000,
            'expected_cash_total' => 175000,
            'actual_cash_counted' => 175000,
            'difference_amount' => 0,
            'notes' => 'Pas tanpa selisih',
        ]);

        // Out-of-range noise (2026-11-20) that must NOT pollute 2026-11-27 summary
        $oldPaidAt = CarbonImmutable::create(2026, 11, 20, 12, 0, 0, 'Asia/Jakarta');
        $oldOrder = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261120-OLD01',
            token: str_repeat('d', 48),
            table: $table,
            queueDate: '2026-11-20',
            queueNumber: 1,
            status: OrderStatus::SelesaiDiantar,
            totalAmount: 500000,
            refundedAmount: 50000,
            method: PaymentMethod::Cash,
            paidAt: $oldPaidAt,
            servedAt: $oldPaidAt->addMinutes(5),
            cashierName: 'Sari',
            customerName: 'Lama'
        );

        $oldRefund = OrderRefund::create([
            'order_id' => $oldOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::CashDrawer,
            'refund_amount' => 50000,
            'reason' => 'Lama',
            'cashier_name_snapshot' => 'Sari',
        ]);
        $oldRefund->forceFill([
            'created_at' => $oldPaidAt->addMinutes(20),
            'updated_at' => $oldPaidAt->addMinutes(20),
        ])->save();

        Expense::create([
            'expense_date' => '2026-11-20',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Kas keluar lama',
            'amount' => 100000,
            'cashier_name_snapshot' => 'Sari',
            'created_by_user_id' => $cashier->id,
        ]);

        Expense::create([
            'expense_date' => '2026-11-20',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::OwnerDirect,
            'description' => 'Belanja owner lama',
            'amount' => 200000,
            'created_by_user_id' => $owner->id,
        ]);

        /** @var OwnerReportService $reportService */
        $reportService = app(OwnerReportService::class);

        $mutableFrom = Carbon::parse('2026-11-27 00:00:00', 'UTC');
        $mutableTo = Carbon::parse('2026-11-27 12:00:00', 'Asia/Jakarta');

        $summary = $reportService->getSummary($mutableFrom, $mutableTo);
        // Non-mutating check on caller's Carbon instances
        $this->assertSame('UTC', $mutableFrom->timezoneName);

        $this->assertSame('2026-11-27', $summary['from']);
        $this->assertSame('2026-11-27', $summary['to']);
        $this->assertSame(200000, $summary['gross_revenue']);
        $this->assertSame(100000, $summary['cash_revenue']);
        $this->assertSame(80000, $summary['qris_revenue']);
        $this->assertSame(20000, $summary['manual_non_cash_revenue']);
        $this->assertSame(10000, $summary['cash_drawer_refunds']);
        $this->assertSame(30000, $summary['owner_transfer_refunds']);
        $this->assertSame(40000, $summary['total_refunds']);
        $this->assertSame(1, $summary['owner_transfer_pending_count']);
        $this->assertSame(30000, $summary['owner_transfer_pending_amount']);
        $this->assertSame(160000, $summary['net_revenue']);
        $this->assertSame(15000, $summary['cashier_drawer_expenses']);
        $this->assertSame(35000, $summary['owner_direct_expenses']);
        $this->assertSame(50000, $summary['total_expenses']);
        $this->assertSame(110000, $summary['estimated_profit']);
        $this->assertSame(20.0, $summary['average_delivery_minutes']);
        $this->assertSame(3, $summary['completed_orders_count']);
        $this->assertSame(1, $summary['late_orders_count']);
        $this->assertCount(1, $summary['closings']);
        $this->assertSame('2026-11-27', $summary['closings'][0]['closing_date']);

        $byMethod = collect($summary['revenue_by_method'])->keyBy('method');
        $this->assertSame(90000, $byMethod->get('cash')['net']);
        $this->assertSame(50000, $byMethod->get('qris_midtrans')['net']);
        $this->assertSame(20000, $byMethod->get('manual_non_cash')['net']);
        $this->assertSame(
            $summary['net_revenue'],
            collect($summary['revenue_by_method'])->sum('net')
        );

        // Reversed range is automatically normalized
        $swappedSummary = $reportService->getSummary(
            CarbonImmutable::create(2026, 11, 27, 12, 0, 0, 'Asia/Jakarta'),
            CarbonImmutable::create(2026, 11, 20, 12, 0, 0, 'Asia/Jakarta')
        );
        $this->assertSame('2026-11-20', $swappedSummary['from']);
        $this->assertSame('2026-11-27', $swappedSummary['to']);
        $this->assertSame(700000, $swappedSummary['gross_revenue']);

        // Dashboard Inertia endpoint matches exact numbers
        $this->actingAs($owner)
            ->get('/owner/dashboard?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Dashboard')
                ->where('summary.gross_revenue', 200000)
                ->where('summary.total_refunds', 40000)
                ->where('summary.cash_drawer_refunds', 10000)
                ->where('summary.owner_transfer_refunds', 30000)
                ->where('summary.net_revenue', 160000)
                ->where('summary.cashier_drawer_expenses', 15000)
                ->where('summary.owner_direct_expenses', 35000)
                ->where('summary.total_expenses', 50000)
                ->where('summary.estimated_profit', 110000)
                ->where('summary.average_delivery_minutes', fn ($val) => (float) $val === 20.0)
                ->where('summary.late_orders_count', 1)
                ->has('summary.top_menus', 3)
                ->has('summary.closings', 1)
            );

        // Unified expenses page combines both sources without duplicating
        $this->actingAs($owner)
            ->get('/owner/expenses?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Expenses')
                ->has('expenses', 2)
                ->where('totals.total', 50000)
                ->where('totals.cashier_drawer', 15000)
                ->where('totals.owner_direct', 35000)
            );

        // Empty range returns null average_delivery_minutes
        $emptySummary = $reportService->getSummary(
            CarbonImmutable::create(2026, 10, 1, 0, 0, 0, 'Asia/Jakarta'),
            CarbonImmutable::create(2026, 10, 2, 0, 0, 0, 'Asia/Jakarta')
        );
        $this->assertNull($emptySummary['average_delivery_minutes']);
        $this->assertSame(0, $emptySummary['gross_revenue']);
    }

    public function test_owner_can_mark_owner_transfer_refund_paid_and_export_csv(): void
    {
        $jakartaNow = CarbonImmutable::create(2026, 11, 27, 16, 0, 0, 'Asia/Jakarta');
        $this->travelTo($jakartaNow);
        $this->seed();
        Storage::fake('public');

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();
        $category = ExpenseCategory::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        // 1. Owner records direct expense with receipt photo
        $receipt = UploadedFile::fake()->image('nota.jpg', 400, 400);
        $this->actingAs($owner)
            ->from('/owner/expenses')
            ->post('/owner/expenses', [
                'expense_category_id' => $category->id,
                'amount' => 45000,
                'description' => '+Belanja Minyak Goreng',
                'expense_date' => '2026-11-27',
                'receipt_image' => $receipt,
            ])
            ->assertRedirect('/owner/expenses')
            ->assertSessionHasNoErrors();

        $ownerExpense = Expense::query()->where('source', ExpenseSource::OwnerDirect)->latest('id')->firstOrFail();
        $this->assertNull($ownerExpense->cashier_name_snapshot);
        $this->assertSame($owner->id, $ownerExpense->created_by_user_id);
        $this->assertNotNull($ownerExpense->receipt_image_path);
        Storage::disk('public')->assertExists($ownerExpense->receipt_image_path);

        // Cashier drawer expense cannot be deleted by Owner (422)
        $drawerExpense = Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Es batu',
            'amount' => 15000,
            'cashier_name_snapshot' => 'Rina',
            'created_by_user_id' => $cashier->id,
        ]);

        $this->actingAs($owner)
            ->deleteJson("/owner/expenses/{$drawerExpense->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('expense');
        $this->assertDatabaseHas('expenses', ['id' => $drawerExpense->id]);

        // Owner expense can be created via JSON (201) and deleted cleanly with receipt cleanup
        $receipt2 = UploadedFile::fake()->image('nota2.png', 300, 300);
        $jsonCreate = $this->actingAs($owner)
            ->postJson('/owner/expenses', [
                'expense_category_id' => $category->id,
                'amount' => 25000,
                'description' => 'Sabun cuci piring',
                'expense_date' => '2026-11-27',
                'receipt_image' => $receipt2,
            ])
            ->assertCreated();

        $deletableId = (int) $jsonCreate->json('expense.id');
        $deletableExpense = Expense::findOrFail($deletableId);
        $deletablePath = $deletableExpense->receipt_image_path;
        Storage::disk('public')->assertExists($deletablePath);

        $this->actingAs($owner)
            ->deleteJson("/owner/expenses/{$deletableId}")
            ->assertOk();
        $this->assertDatabaseMissing('expenses', ['id' => $deletableId]);
        Storage::disk('public')->assertMissing($deletablePath);

        // Owner can create & toggle expense category
        $this->actingAs($owner)
            ->from('/owner/expenses')
            ->post('/owner/expense-categories', ['name' => 'Perawatan Dapur'])
            ->assertRedirect('/owner/expenses')
            ->assertSessionHasNoErrors();
        $newCategory = ExpenseCategory::where('name', 'Perawatan Dapur')->firstOrFail();
        $this->assertTrue($newCategory->is_active);

        $this->actingAs($owner)
            ->patchJson("/owner/expense-categories/{$newCategory->id}/toggle")
            ->assertOk();
        $this->assertFalse($newCategory->fresh()->is_active);

        // 2. Owner marks owner_transfer refund as transferred
        $order = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-EXP01',
            token: str_repeat('e', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 9,
            status: OrderStatus::Dibatalkan,
            totalAmount: 50000,
            refundedAmount: 50000,
            method: PaymentMethod::QrisMidtrans,
            paidAt: $jakartaNow->subHours(2),
            servedAt: null,
            cashierName: 'Rina',
            customerName: '=CMD()'
        );

        $transferRefund = OrderRefund::create([
            'order_id' => $order->id,
            'refund_type' => RefundType::Full,
            'refund_method' => RefundMethod::OwnerTransfer,
            'refund_amount' => 50000,
            'reason' => '@Stok habis',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => OwnerTransferStatus::Pending,
        ]);

        $drawerRefund = OrderRefund::create([
            'order_id' => $order->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::CashDrawer,
            'refund_amount' => 10000,
            'reason' => 'Refund tunai',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => null,
        ]);

        // Marking cash_drawer refund as transferred is rejected 422
        $this->actingAs($owner)
            ->patchJson("/owner/refunds/{$drawerRefund->id}/mark-transferred")
            ->assertStatus(422)
            ->assertJsonValidationErrors('refund');

        // Marking pending owner_transfer succeeds & writes audit log
        $this->actingAs($owner)
            ->patchJson("/owner/refunds/{$transferRefund->id}/mark-transferred")
            ->assertOk()
            ->assertJsonPath('refund.owner_transfer_status', OwnerTransferStatus::Transferred->value)
            ->assertJsonPath('refund.transferred_by_user_id', $owner->id);

        $transferRefund->refresh();
        $this->assertSame(OwnerTransferStatus::Transferred, $transferRefund->owner_transfer_status);
        $this->assertNotNull($transferRefund->transferred_at);
        $this->assertSame($owner->id, $transferRefund->transferred_by_user_id);

        $this->assertDatabaseHas('order_audit_logs', [
            'order_id' => $order->id,
            'action' => 'owner_transfer_refund_paid',
            'actor_user_id' => $owner->id,
        ]);

        // Re-marking already transferred refund is rejected 422
        $this->actingAs($owner)
            ->patchJson("/owner/refunds/{$transferRefund->id}/mark-transferred")
            ->assertStatus(422)
            ->assertJsonValidationErrors('refund');

        // Refunds page renders properly
        $this->actingAs($owner)
            ->get('/owner/refunds?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Refunds')
                ->has('refunds', 2)
            );

        // 3. Owner updates cashier account password without double-hashing
        $this->actingAs($owner)
            ->get('/owner/accounts')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/Accounts')
                ->has('accounts', 2)
            );

        $this->actingAs($owner)
            ->putJson("/owner/accounts/{$cashier->id}/password", [
                'password' => 'SandiKasirBaru99',
                'password_confirmation' => 'Mismatch',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');

        $this->actingAs($owner)
            ->putJson("/owner/accounts/{$cashier->id}/password", [
                'password' => 'SandiKasirBaru99',
                'password_confirmation' => 'SandiKasirBaru99',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('SandiKasirBaru99', $cashier->fresh()->password));
        $this->assertDatabaseHas('order_audit_logs', [
            'action' => 'account_password_updated',
            'actor_user_id' => $owner->id,
        ]);

        // 4. Cashier closing for closings CSV
        CashierClosing::create([
            'closing_date' => '2026-11-27',
            'user_id' => $cashier->id,
            'cashier_name_snapshot' => 'Rina',
            'opening_cash' => 50000,
            'expected_cash_sales' => 0,
            'expected_qris_midtrans_total' => 50000,
            'expected_manual_non_cash_total' => 0,
            'total_cash_drawer_refunds' => 10000,
            'total_cash_drawer_expenses' => 15000,
            'expected_cash_total' => 25000,
            'actual_cash_counted' => 20000,
            'difference_amount' => -5000,
            'notes' => '-Selisih kecil',
        ]);

        // 5. CSV Exports (income, expenses, refunds, closings) with UTF-8 BOM & formula neutralization
        $incomeCsvResponse = $this->actingAs($owner)
            ->get('/owner/exports?type=income&from=2026-11-27&to=2026-11-27');
        $incomeCsvResponse->assertOk();
        $this->assertStringContainsString('text/csv', (string) $incomeCsvResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $incomeCsvResponse->headers->get('Cache-Control'));
        $incomeContent = $incomeCsvResponse->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $incomeContent);
        $this->assertStringContainsString('ASF-261127-EXP01', $incomeContent);
        $this->assertStringContainsString("'=CMD()", $incomeContent);
        $this->assertStringContainsString('50000', $incomeContent);

        $expensesCsvContent = $this->actingAs($owner)
            ->get('/owner/exports?type=expenses&from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $expensesCsvContent);
        $this->assertStringContainsString("'+Belanja Minyak Goreng", $expensesCsvContent);
        $this->assertStringContainsString('45000', $expensesCsvContent);
        $this->assertStringContainsString('15000', $expensesCsvContent);

        $refundsCsvContent = $this->actingAs($owner)
            ->get('/owner/exports?type=refunds&from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $refundsCsvContent);
        $this->assertStringContainsString("'@Stok habis", $refundsCsvContent);
        $this->assertStringContainsString('Sudah Ditransfer', $refundsCsvContent);

        $closingsCsvContent = $this->actingAs($owner)
            ->get('/owner/exports?type=closings&from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $closingsCsvContent);
        $this->assertStringContainsString("'-Selisih kecil", $closingsCsvContent);
        // Pure negative integer difference_amount stays numeric without leading apostrophe
        $this->assertStringContainsString(',-5000,', $closingsCsvContent);

        // Illegal export type rejected with 422
        $this->actingAs($owner)
            ->get('/owner/exports?type=invalid_type&from=2026-11-27&to=2026-11-27')
            ->assertStatus(422);

        /** @var OwnerReportService $service */
        $service = app(OwnerReportService::class);
        $this->expectException(ValidationException::class);
        $service->exportCsv('illegal', $jakartaNow, $jakartaNow);
    }

    public function test_owner_audit_logs_merges_order_audit_and_cashier_duty_logs(): void
    {
        $jakartaNow = CarbonImmutable::create(2026, 11, 27, 15, 0, 0, 'Asia/Jakarta');
        $this->travelTo($jakartaNow->subMinutes(20));
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();

        // Trigger real CashierDutyService::switchDutyName via endpoint (creates CashierDutyLog + cashier_duty_switched OrderAuditLog)
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Sari'])
            ->assertOk();

        $dutyLog = CashierDutyLog::query()->latest('id')->firstOrFail();

        $order = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-AUD01',
            token: str_repeat('f', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 4,
            status: OrderStatus::DicetakDapur,
            totalAmount: 30000,
            refundedAmount: 0,
            method: PaymentMethod::Cash,
            paidAt: $jakartaNow->subMinutes(30),
            servedAt: null,
            cashierName: 'Rina',
            customerName: 'Tono'
        );

        // Trigger real KitchenPrintService::recordReprint (records kitchen_ticket_reprinted)
        $this->travelTo($jakartaNow->subMinutes(5));
        app(KitchenPrintService::class)->recordReprint($order, 'Sari', $cashier);

        // Out-of-range duty log should be excluded
        $this->travelTo($jakartaNow);
        CashierDutyLog::create([
            'user_id' => $cashier->id,
            'cashier_name' => 'Lama',
            'started_at' => $jakartaNow->subDays(10),
            'ended_at' => $jakartaNow->subDays(10)->addHours(4),
        ]);

        $this->actingAs($owner)
            ->get('/owner/audit-logs?from=2026-11-27&to=2026-11-27')
            ->assertOk()
            ->assertInertia(function (Assert $page): void {
                $page->component('Owner/AuditLogs')
                    ->has('logs', 3)
                    ->where('totalCount', 3)
                    ->where('truncated', false)
                    ->where('logs.0.kind', 'order_audit')
                    ->where('logs.0.action', 'kitchen_ticket_reprinted')
                    ->where('logs.0.action_label', 'Cetak Ulang Dapur')
                    ->where('logs.0.order_code', 'ASF-261127-AUD01');

                $actions = array_column($page->toArray()['props']['logs'], 'action');
                $this->assertContains('cashier_duty_switched', $actions);
                $this->assertContains('cashier_duty_started', $actions);
            });

        $this->actingAs($owner)
            ->get('/owner/audit-logs?from=2026-11-27&to=2026-11-27&kind=cashier_duty')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/AuditLogs')
                ->has('logs', 1)
                ->where('logs.0.id', 'duty-'.$dutyLog->id)
                ->where('logs.0.action', 'cashier_duty_started')
                ->where('logs.0.action_label', 'Mulai Shift Kasir Jaga')
            );

        $this->actingAs($owner)
            ->get('/owner/audit-logs?from=2026-11-27&to=2026-11-27&action=kitchen_ticket_reprinted')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/AuditLogs')
                ->has('logs', 1)
                ->where('logs.0.action', 'kitchen_ticket_reprinted')
                ->where('logs.0.action_label', 'Cetak Ulang Dapur')
                ->where('logs.0.order_code', 'ASF-261127-AUD01')
            );

        $this->actingAs($owner)
            ->get('/owner/audit-logs?from=2026-11-27&to=2026-11-27&action=cashier_duty_switched')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Owner/AuditLogs')
                ->has('logs', 1)
                ->where('logs.0.action', 'cashier_duty_switched')
                ->where('logs.0.action_label', 'Pergantian Kasir Jaga')
                ->where('logs.0.cashier_name_snapshot', 'Sari')
            );
    }

    public function test_cashier_cannot_access_owner_reports_or_exports(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('tipe', TableType::Takeaway)->firstOrFail();
        $category = ExpenseCategory::query()->where('is_active', true)->orderBy('id')->firstOrFail();

        $expense = Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $category->id,
            'source' => ExpenseSource::OwnerDirect,
            'description' => 'Belanja',
            'amount' => 10000,
            'created_by_user_id' => $owner->id,
        ]);

        $order = $this->createPaidOrderWithPayment(
            orderCode: 'ASF-261127-SEC01',
            token: str_repeat('g', 48),
            table: $table,
            queueDate: '2026-11-27',
            queueNumber: 1,
            status: OrderStatus::Dibatalkan,
            totalAmount: 25000,
            refundedAmount: 25000,
            method: PaymentMethod::QrisMidtrans,
            paidAt: now(),
            servedAt: null,
            cashierName: 'Rina',
            customerName: 'Pelanggan'
        );

        $refund = OrderRefund::create([
            'order_id' => $order->id,
            'refund_type' => RefundType::Full,
            'refund_method' => RefundMethod::OwnerTransfer,
            'refund_amount' => 25000,
            'reason' => 'Batal',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => OwnerTransferStatus::Pending,
        ]);

        // Guests redirected to login
        $this->get('/owner/expenses')->assertRedirect('/login');
        $this->get('/owner/refunds')->assertRedirect('/login');
        $this->get('/owner/audit-logs')->assertRedirect('/login');
        $this->get('/owner/accounts')->assertRedirect('/login');
        $this->get('/owner/exports?type=income')->assertRedirect('/login');

        // Cashier forbidden (403) across all Owner report, expense, refund, audit, account, and export endpoints
        $this->actingAs($cashier)->get('/owner/dashboard')->assertForbidden();
        $this->actingAs($cashier)->get('/owner/exports?type=income')->assertForbidden();
        $this->actingAs($cashier)->get('/owner/expenses')->assertForbidden();
        $this->actingAs($cashier)->post('/owner/expenses', [
            'expense_category_id' => $category->id,
            'amount' => 10000,
            'description' => 'Hack',
            'expense_date' => '2026-11-27',
        ])->assertForbidden();
        $this->actingAs($cashier)->delete("/owner/expenses/{$expense->id}")->assertForbidden();
        $this->actingAs($cashier)->post('/owner/expense-categories', ['name' => 'Hack'])->assertForbidden();
        $this->actingAs($cashier)->patch("/owner/expense-categories/{$category->id}/toggle")->assertForbidden();
        $this->actingAs($cashier)->get('/owner/refunds')->assertForbidden();
        $this->actingAs($cashier)->patch("/owner/refunds/{$refund->id}/mark-transferred")->assertForbidden();
        $this->actingAs($cashier)->get('/owner/audit-logs')->assertForbidden();
        $this->actingAs($cashier)->get('/owner/accounts')->assertForbidden();
        $this->actingAs($cashier)->put("/owner/accounts/{$owner->id}/password", [
            'password' => 'Hack12345',
            'password_confirmation' => 'Hack12345',
        ])->assertForbidden();
    }

    private function createPaidOrderWithPayment(
        string $orderCode,
        string $token,
        DiningTable $table,
        string $queueDate,
        int $queueNumber,
        OrderStatus $status,
        int $totalAmount,
        int $refundedAmount,
        PaymentMethod $method,
        CarbonInterface $paidAt,
        ?CarbonInterface $servedAt,
        string $cashierName,
        ?string $customerName = null,
        ?string $fallbackChannel = null
    ): Order {
        $order = Order::create([
            'order_code' => $orderCode,
            'public_token' => $token,
            'order_type' => $table->tipe,
            'dining_table_id' => $table->id,
            'customer_name' => $customerName,
            'queue_date' => $queueDate,
            'queue_number' => $queueNumber,
            'status' => $status,
            'total_amount' => $totalAmount,
            'refunded_amount' => $refundedAmount,
            'cashier_name_snapshot' => $cashierName,
            'paid_at' => $paidAt,
            'served_at' => $servedAt,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'method' => $method,
            'fallback_channel' => $fallbackChannel,
            'status' => PaymentStatus::Paid,
            'amount' => $totalAmount,
            'cash_received' => $method === PaymentMethod::Cash ? $totalAmount : null,
            'change_amount' => $method === PaymentMethod::Cash ? 0 : null,
            'cashier_name_snapshot' => $cashierName,
            'paid_at' => $paidAt,
        ]);

        return $order;
    }
}
