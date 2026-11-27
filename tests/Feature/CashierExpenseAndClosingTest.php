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
use App\Models\DiningTable;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\User;
use App\Services\CashierClosingService;
use App\Services\CashierExpenseService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashierExpenseAndClosingTest extends TestCase
{
    use RefreshDatabase;

    public function test_drawer_expense_saves_with_cashier_drawer_source_and_does_not_expose_owner_expenses(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 27, 13, 30, 0, 'Asia/Jakarta'));
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $activeCategory = ExpenseCategory::query()->where('is_active', true)->orderBy('id')->firstOrFail();
        $inactiveCategory = ExpenseCategory::create([
            'name' => 'Kategori Nonaktif',
            'is_active' => false,
        ]);

        // Must fill Nama Kasir Jaga first before recording drawer expense
        $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $activeCategory->id,
                'amount' => 25000,
                'description' => 'Beli gas 3kg',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Owner direct expense today and drawer expense yesterday must never leak into cashier drawer page
        $ownerDirectToday = Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $activeCategory->id,
            'source' => ExpenseSource::OwnerDirect,
            'description' => 'Bayar sewa kios owner',
            'amount' => 1500000,
            'receipt_image_path' => null,
            'cashier_name_snapshot' => null,
            'created_by_user_id' => $owner->id,
        ]);

        $drawerYesterday = Expense::create([
            'expense_date' => '2026-11-26',
            'expense_category_id' => $activeCategory->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Es batu kemarin',
            'amount' => 12000,
            'receipt_image_path' => null,
            'cashier_name_snapshot' => 'Sari',
            'created_by_user_id' => $cashier->id,
        ]);

        // Spoofed source and expense_date fields must be ignored by controller/service
        $response = $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $activeCategory->id,
                'amount' => 35000,
                'description' => '  Beli es batu dan plastik  ',
                'source' => ExpenseSource::OwnerDirect->value,
                'expense_date' => '2020-01-01',
            ]);

        $response->assertCreated()
            ->assertJsonPath('expense.source', ExpenseSource::CashierDrawer->value)
            ->assertJsonPath('expense.expense_date', '2026-11-27')
            ->assertJsonPath('expense.description', 'Beli es batu dan plastik')
            ->assertJsonPath('expense.amount', 35000)
            ->assertJsonPath('expense.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('total_today', 35000);

        $savedExpense = Expense::query()->latest('id')->firstOrFail();
        $this->assertSame(ExpenseSource::CashierDrawer, $savedExpense->source);
        $this->assertSame('2026-11-27', $savedExpense->expense_date->toDateString());
        $this->assertSame('Rina', $savedExpense->cashier_name_snapshot);
        $this->assertNull($savedExpense->receipt_image_path);
        $this->assertSame($cashier->id, $savedExpense->created_by_user_id);

        // Non-JSON Inertia form submit redirects back with success flash
        $this->actingAs($cashier)
            ->from('/kasir/expenses')
            ->post('/kasir/expenses', [
                'expense_category_id' => $activeCategory->id,
                'amount' => 15000,
                'description' => 'Air galon dapur',
            ])
            ->assertRedirect('/kasir/expenses')
            ->assertSessionHas('success');

        // GET /kasir/expenses exposes only today's cashier_drawer rows
        $this->actingAs($cashier)
            ->get('/kasir/expenses')
            ->assertOk()
            ->assertInertia(function (Assert $page) use ($ownerDirectToday, $drawerYesterday): void {
                $page->component('Cashier/DrawerExpenses')
                    ->where('activeCashierName', 'Rina')
                    ->where('todayDate', '2026-11-27')
                    ->where('totalToday', 50000)
                    ->has('categories', 4)
                    ->has('expenses', 2)
                    ->where('expenses.0.source', ExpenseSource::CashierDrawer->value)
                    ->where('expenses.1.source', ExpenseSource::CashierDrawer->value);

                $expenseProps = $page->toArray()['props']['expenses'];
                $returnedIds = array_column($expenseProps, 'id');
                $this->assertNotContains($ownerDirectToday->id, $returnedIds);
                $this->assertNotContains($drawerYesterday->id, $returnedIds);
            });

        // Cashier is blocked 403 from owner expenses
        $this->actingAs($cashier)
            ->get('/owner/expenses')
            ->assertForbidden();

        // Validation guards: zero amount, blank description, inactive category
        $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $activeCategory->id,
                'amount' => 0,
                'description' => 'Valid',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $activeCategory->id,
                'amount' => 10000,
                'description' => '   ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('description');

        $this->actingAs($cashier)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $inactiveCategory->id,
                'amount' => 10000,
                'description' => 'Belanja sayur',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('expense_category_id');

        // Direct service validation + non-mutating input date check
        /** @var CashierExpenseService $expenseService */
        $expenseService = app(CashierExpenseService::class);
        $mutableDate = Carbon::parse('2026-11-27 18:30:00', 'UTC');
        $serviceExpense = $expenseService->recordDrawerExpense(
            $activeCategory->id,
            10000,
            'Kertas struk cadangan',
            'Rina',
            $mutableDate,
            $cashier
        );
        $this->assertSame('UTC', $mutableDate->timezoneName);
        $this->assertSame('2026-11-28', $serviceExpense->expense_date->toDateString());

        $this->expectException(ValidationException::class);
        $expenseService->recordDrawerExpense($activeCategory->id, 0, 'Invalid', 'Rina');
    }

    public function test_closing_formula_combines_cash_sales_drawer_refunds_and_drawer_expenses_accurately(): void
    {
        $jakartaToday = CarbonImmutable::create(2026, 11, 27, 14, 0, 0, 'Asia/Jakarta');
        $this->travelTo($jakartaToday);
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $table = DiningTable::where('kode_unik', 'takeaway')->firstOrFail();
        $expenseCategory = ExpenseCategory::query()->where('is_active', true)->firstOrFail();
        $menuCategory = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $menuItem = MenuItem::create([
            'menu_category_id' => $menuCategory->id,
            'name' => 'Ayam Bakar',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        // Helper closure to create orders + payments cleanly
        $createOrderWithPayment = function (
            string $code,
            OrderStatus $orderStatus,
            PaymentMethod $method,
            PaymentStatus $paymentStatus,
            int $amount,
            ?CarbonImmutable $paidAt,
            CarbonImmutable $createdAt
        ) use ($table, $menuItem): array {
            $order = Order::create([
                'order_code' => $code,
                'public_token' => bin2hex(random_bytes(24)),
                'order_type' => TableType::Takeaway,
                'dining_table_id' => $table->id,
                'customer_name' => 'Pelanggan '.$code,
                'queue_date' => $paidAt?->toDateString(),
                'queue_number' => $paidAt ? random_int(100, 99999) : null,
                'status' => $orderStatus,
                'total_amount' => $amount,
                'refunded_amount' => 0,
                'cashier_name_snapshot' => $paidAt ? 'Rina' : null,
                'paid_at' => $paidAt,
            ]);
            $order->created_at = $createdAt;
            $order->updated_at = $createdAt;
            $order->save();

            OrderItem::create([
                'order_id' => $order->id,
                'menu_item_id' => $menuItem->id,
                'menu_name_snapshot' => $menuItem->name,
                'unit_price_snapshot' => $amount,
                'quantity' => 1,
                'cancelled_quantity' => 0,
                'subtotal' => $amount,
            ]);

            $payment = Payment::create([
                'order_id' => $order->id,
                'method' => $method,
                'fallback_channel' => $method === PaymentMethod::ManualNonCash ? 'EDC' : null,
                'status' => $paymentStatus,
                'amount' => $amount,
                'cashier_name_snapshot' => $paidAt ? 'Rina' : null,
                'paid_at' => $paidAt,
            ]);
            $payment->created_at = $createdAt;
            $payment->updated_at = $createdAt;
            $payment->save();

            return [$order, $payment];
        };

        // Today paid sales: Cash 200.000, QRIS 150.000, ManualNonCash 50.000
        [$cashOrder] = $createOrderWithPayment(
            'ASF-TODAY-CASH',
            OrderStatus::SelesaiDiantar,
            PaymentMethod::Cash,
            PaymentStatus::Paid,
            200000,
            $jakartaToday->setTime(10, 30),
            $jakartaToday->setTime(10, 25)
        );

        [$qrisOrder] = $createOrderWithPayment(
            'ASF-TODAY-QRIS',
            OrderStatus::DicetakDapur,
            PaymentMethod::QrisMidtrans,
            PaymentStatus::Paid,
            150000,
            $jakartaToday->setTime(11, 15),
            $jakartaToday->setTime(11, 14)
        );

        $createOrderWithPayment(
            'ASF-TODAY-MANUAL',
            OrderStatus::SelesaiDiantar,
            PaymentMethod::ManualNonCash,
            PaymentStatus::Paid,
            50000,
            $jakartaToday->setTime(12, 0),
            $jakartaToday->setTime(11, 58)
        );

        // Distractors: pending cash today 99.000 & paid cash yesterday 77.000
        $createOrderWithPayment(
            'ASF-TODAY-PENDING',
            OrderStatus::MenungguTunai,
            PaymentMethod::Cash,
            PaymentStatus::Pending,
            99000,
            null,
            $jakartaToday->setTime(12, 30)
        );

        $yesterday = $jakartaToday->subDay();
        [$yesterdayOrder] = $createOrderWithPayment(
            'ASF-YESTERDAY-CASH',
            OrderStatus::SelesaiDiantar,
            PaymentMethod::Cash,
            PaymentStatus::Paid,
            77000,
            $yesterday->setTime(21, 0),
            $yesterday->setTime(20, 55)
        );

        // Refunds: today cash_drawer 20.000, today owner_transfer 30.000 (ignored for drawer), yesterday cash_drawer 15.000 (ignored)
        $drawerRefundToday = OrderRefund::create([
            'order_id' => $cashOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::CashDrawer,
            'refund_amount' => 20000,
            'reason' => 'Kurang 1 porsi',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => null,
        ]);
        $drawerRefundToday->created_at = $jakartaToday->setTime(12, 40);
        $drawerRefundToday->save();

        $ownerTransferToday = OrderRefund::create([
            'order_id' => $qrisOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::OwnerTransfer,
            'refund_amount' => 30000,
            'reason' => 'Transfer owner',
            'cashier_name_snapshot' => 'Rina',
            'owner_transfer_status' => OwnerTransferStatus::Pending,
        ]);
        $ownerTransferToday->created_at = $jakartaToday->setTime(12, 45);
        $ownerTransferToday->save();

        $drawerRefundYesterday = OrderRefund::create([
            'order_id' => $yesterdayOrder->id,
            'refund_type' => RefundType::Partial,
            'refund_method' => RefundMethod::CashDrawer,
            'refund_amount' => 15000,
            'reason' => 'Refund kemarin',
            'cashier_name_snapshot' => 'Sari',
            'owner_transfer_status' => null,
        ]);
        $drawerRefundYesterday->created_at = $yesterday->setTime(21, 15);
        $drawerRefundYesterday->save();

        // Expenses: today cashier_drawer 25.000, today owner_direct 100.000 (ignored), yesterday cashier_drawer 12.000 (ignored)
        Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $expenseCategory->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Beli minyak goreng',
            'amount' => 25000,
            'cashier_name_snapshot' => 'Rina',
            'created_by_user_id' => $cashier->id,
        ]);

        Expense::create([
            'expense_date' => '2026-11-27',
            'expense_category_id' => $expenseCategory->id,
            'source' => ExpenseSource::OwnerDirect,
            'description' => 'Belanja stok owner',
            'amount' => 100000,
            'cashier_name_snapshot' => null,
            'created_by_user_id' => $owner->id,
        ]);

        Expense::create([
            'expense_date' => '2026-11-26',
            'expense_category_id' => $expenseCategory->id,
            'source' => ExpenseSource::CashierDrawer,
            'description' => 'Kas keluar kemarin',
            'amount' => 12000,
            'cashier_name_snapshot' => 'Sari',
            'created_by_user_id' => $cashier->id,
        ]);

        // Verify previewClosing with a mutable UTC Carbon representing 2026-11-27 14:00 WIB (07:00 UTC)
        /** @var CashierClosingService $closingService */
        $closingService = app(CashierClosingService::class);
        $utcInput = Carbon::create(2026, 11, 27, 7, 0, 0, 'UTC');
        $preview = $closingService->previewClosing($utcInput, 50000);

        $this->assertSame('UTC', $utcInput->timezoneName);
        $this->assertSame('2026-11-27', $preview['closing_date']);
        $this->assertSame(50000, $preview['opening_cash']);
        $this->assertSame(200000, $preview['expected_cash_sales']);
        $this->assertSame(150000, $preview['expected_qris_midtrans_total']);
        $this->assertSame(50000, $preview['expected_manual_non_cash_total']);
        $this->assertSame(400000, $preview['total_gross_sales']);
        $this->assertSame(20000, $preview['total_cash_drawer_refunds']);
        $this->assertSame(30000, $preview['total_owner_transfer_refunds']);
        $this->assertSame(25000, $preview['total_cash_drawer_expenses']);
        $this->assertSame(205000, $preview['expected_cash_total']);
        $this->assertSame(1, $preview['active_orders_count']);
        $this->assertSame(1, $preview['unpaid_orders_count']);
        $this->assertFalse($preview['already_closed']);

        // Set active cashier duty name & submit closing
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        $response = $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 50000,
                'actual_cash_counted' => 200000,
                'notes' => '  Selisih uang kembalian Rp 5.000  ',
            ]);

        $response->assertCreated()
            ->assertJsonPath('closing.closing_date', '2026-11-27')
            ->assertJsonPath('closing.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('closing.opening_cash', 50000)
            ->assertJsonPath('closing.expected_cash_sales', 200000)
            ->assertJsonPath('closing.expected_qris_midtrans_total', 150000)
            ->assertJsonPath('closing.expected_manual_non_cash_total', 50000)
            ->assertJsonPath('closing.total_cash_drawer_refunds', 20000)
            ->assertJsonPath('closing.total_cash_drawer_expenses', 25000)
            ->assertJsonPath('closing.expected_cash_total', 205000)
            ->assertJsonPath('closing.actual_cash_counted', 200000)
            ->assertJsonPath('closing.difference_amount', -5000)
            ->assertJsonPath('closing.notes', 'Selisih uang kembalian Rp 5.000');

        $closing = CashierClosing::query()->whereDate('closing_date', '2026-11-27')->firstOrFail();
        $this->assertSame($cashier->id, $closing->user_id);
        $this->assertSame(205000, $closing->expected_cash_total);
        $this->assertSame(-5000, $closing->difference_amount);

        $auditLog = OrderAuditLog::query()
            ->where('action', 'cashier_day_closed')
            ->latest('id')
            ->first();
        $this->assertNotNull($auditLog);
        $this->assertNull($auditLog->order_id);
        $this->assertSame($cashier->id, $auditLog->actor_user_id);
        $this->assertSame('Rina', $auditLog->cashier_name_snapshot);
        $this->assertSame('Selisih uang kembalian Rp 5.000', $auditLog->reason);
    }

    public function test_cannot_submit_duplicate_closing_for_same_date(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 27, 21, 0, 0, 'Asia/Jakarta'));
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        // Must fill Nama Kasir Jaga first
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 0,
                'actual_cash_counted' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Negative opening_cash or actual_cash_counted are rejected 422
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => -100,
                'actual_cash_counted' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('opening_cash');

        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 0,
                'actual_cash_counted' => -500,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('actual_cash_counted');

        // First closing succeeds
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 100000,
                'actual_cash_counted' => 100000,
                'notes' => 'Pas tanpa transaksi',
            ])
            ->assertCreated()
            ->assertJsonPath('closing.difference_amount', 0);

        // Second closing on same date is rejected 422 on closing_date
        $this->actingAs($cashier)
            ->postJson('/kasir/closing', [
                'opening_cash' => 100000,
                'actual_cash_counted' => 100000,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('closing_date');

        $this->assertSame(1, CashierClosing::query()->count());

        // GET /kasir/closing shows existingClosing and already_closed = true
        $this->actingAs($cashier)
            ->get('/kasir/closing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cashier/Closing')
                ->where('todayDate', '2026-11-27')
                ->where('preview.already_closed', true)
                ->where('existingClosing.closing_date', '2026-11-27')
                ->where('existingClosing.cashier_name_snapshot', 'Rina')
                ->where('existingClosing.actual_cash_counted', 100000)
                ->where('existingClosing.difference_amount', 0)
            );
    }

    public function test_owner_can_access_cashier_expense_and_closing_and_guest_is_blocked(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 27, 15, 0, 0, 'Asia/Jakarta'));
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();
        $category = ExpenseCategory::query()->where('is_active', true)->firstOrFail();

        // Guest checks
        $this->get('/kasir/expenses')->assertRedirect('/login');
        $this->post('/kasir/expenses', [])->assertRedirect('/login');
        $this->postJson('/kasir/expenses', [])->assertUnauthorized();
        $this->get('/kasir/closing')->assertRedirect('/login');
        $this->post('/kasir/closing', [])->assertRedirect('/login');
        $this->postJson('/kasir/closing', [])->assertUnauthorized();
        $this->get('/owner/expenses')->assertRedirect('/login');

        // Owner access
        $this->actingAs($owner)
            ->get('/kasir/expenses')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cashier/DrawerExpenses'));

        $this->actingAs($owner)
            ->get('/kasir/closing')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Cashier/Closing'));

        $this->actingAs($owner)
            ->get('/owner/expenses')
            ->assertOk();

        // Owner can also perform drawer expense and closing after setting duty name
        $this->actingAs($owner)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Owner Jaga'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson('/kasir/expenses', [
                'expense_category_id' => $category->id,
                'amount' => 20000,
                'description' => 'Beli es batu',
            ])
            ->assertCreated();

        $this->actingAs($owner)
            ->from('/kasir/closing')
            ->post('/kasir/closing', [
                'opening_cash' => '',
                'actual_cash_counted' => 0,
                'notes' => '   ',
            ])
            ->assertRedirect('/kasir/closing')
            ->assertSessionHas('success');

        $closing = CashierClosing::query()->whereDate('closing_date', '2026-11-27')->firstOrFail();
        $this->assertSame(0, $closing->opening_cash);
        $this->assertSame(-20000, $closing->expected_cash_total);
        $this->assertSame(20000, $closing->difference_amount);
        $this->assertNull($closing->notes);
    }
}
