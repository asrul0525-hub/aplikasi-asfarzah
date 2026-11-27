<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\User;
use App\Services\CashierPaymentService;
use App\Services\OrderCreationService;
use App\Services\ThermalReceiptFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenPrintAndDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_atomic_print_lock_blocks_duplicate_initial_kitchen_print(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $table = DiningTable::create([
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

        $menuItem = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng Spesial',
            'harga' => 25000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $unpaidOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Belum Lunas'
        );

        $cashOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 2, 'notes' => 'tidak pedas']],
            PaymentMethod::Cash,
            'Andi'
        );
        $paidOrder = $cashierPaymentService->confirmCashPayment($cashOrder, 50000, 'Rina');

        // Guest requests must redirect to login
        $this->post("/kasir/orders/{$paidOrder->id}/print-kitchen")->assertRedirect('/login');

        // Missing duty name must reject with 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/print-kitchen")
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        // Set duty name
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Printing an unpaid order must fail with 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$unpaidOrder->id}/print-kitchen")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // First initial print succeeds atomically and transitions DIBAYAR -> DICETAK_DAPUR
        $firstResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/print-kitchen");

        $firstResponse->assertOk()
            ->assertJsonPath('ticket_type', 'kitchen')
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value)
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina');

        $payload = $firstResponse->json('escpos_payload');
        $base64 = $firstResponse->json('escpos_base64');
        $preview = $firstResponse->json('preview_text');

        $this->assertIsString($payload);
        $this->assertSame($payload, base64_decode((string) $base64, true));
        $this->assertStringContainsString('ANTRIAN #001', (string) $preview);
        $this->assertStringContainsString('MEJA 04', (string) $preview);
        $this->assertStringContainsString('2x Nasi Goreng Spesial', (string) $preview);

        $printedOrder = Order::findOrFail($paidOrder->id);
        $this->assertSame(OrderStatus::DicetakDapur, $printedOrder->status);
        $this->assertNotNull($printedOrder->printed_at);
        $this->assertSame('Rina', $printedOrder->cashier_name_snapshot);

        $firstPrintedAt = $printedOrder->printed_at->toIso8601String();

        // Duplicate / concurrent second print must return 409 Conflict suggesting Cetak Ulang
        $secondResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/print-kitchen");

        $secondResponse->assertStatus(409)
            ->assertJsonPath('code', 'ALREADY_PRINTED')
            ->assertJsonPath('suggest_reprint', true)
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);

        $this->assertStringContainsString('Cetak Ulang', (string) $secondResponse->json('message'));
        $this->assertSame($firstPrintedAt, Order::findOrFail($paidOrder->id)->printed_at?->toIso8601String());
    }

    public function test_reprint_logs_audit_and_mark_served_updates_status_and_timestamp(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $table = DiningTable::create([
            'kode_unik' => 'meja-05',
            'nama' => 'Meja 05',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Minuman',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $menuItem = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Es Teh Manis',
            'harga' => 7000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $unpaidOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Menunggu'
        );

        $orderOne = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $menuItem->id, 'quantity' => 2]],
                PaymentMethod::Cash,
                'Budi'
            ),
            20000,
            'Rina'
        );

        $orderTwo = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $menuItem->id, 'quantity' => 1]],
                PaymentMethod::Cash,
                'Sari'
            ),
            10000,
            'Rina'
        );

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Reprint on DIBAYAR (not printed yet) must return 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderOne->id}/reprint-kitchen")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // Mark served on MENUNGGU_BAYAR must return 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$unpaidOrder->id}/mark-served")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // Customer receipt on MENUNGGU_BAYAR must return 422
        $this->actingAs($cashier)
            ->getJson("/kasir/orders/{$unpaidOrder->id}/customer-receipt")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // Print orderOne first
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderOne->id}/print-kitchen")
            ->assertOk();

        // Switch active cashier duty name to Sari without logout
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Sari'])
            ->assertOk();

        // Reprint kitchen ticket logs audit trail with active cashier name snapshot
        $reprintResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderOne->id}/reprint-kitchen");

        $reprintResponse->assertOk()
            ->assertJsonPath('ticket_type', 'kitchen_reprint')
            ->assertJsonPath('order.id', $orderOne->id);

        $reprintPreview = (string) $reprintResponse->json('preview_text');
        $this->assertStringContainsString('[CETAK ULANG]', $reprintPreview);
        $this->assertStringContainsString('ANTRIAN #001', $reprintPreview);

        $auditLog = OrderAuditLog::query()
            ->where('order_id', $orderOne->id)
            ->where('action', 'kitchen_ticket_reprinted')
            ->first();

        $this->assertNotNull($auditLog);
        $this->assertSame($cashier->id, $auditLog->actor_user_id);
        $this->assertSame('Sari', $auditLog->cashier_name_snapshot);

        // Customer receipt endpoint returns valid 32-column thermal receipt
        $receiptResponse = $this->actingAs($cashier)
            ->getJson("/kasir/orders/{$orderOne->id}/customer-receipt");

        $receiptResponse->assertOk()
            ->assertJsonPath('ticket_type', 'customer_receipt')
            ->assertJsonPath('order.id', $orderOne->id);

        $receiptPreview = (string) $receiptResponse->json('preview_text');
        $this->assertStringContainsString('Warung Asfarzah', $receiptPreview);
        $this->assertStringContainsString('Rp 14.000', $receiptPreview);
        foreach (explode("\n", ThermalReceiptFormatter::stripEscPos((string) $receiptResponse->json('escpos_payload'))) as $line) {
            $this->assertLessThanOrEqual(32, mb_strlen($line, 'UTF-8'));
        }

        // Mark served transitions DICETAK_DAPUR -> SELESAI_DIANTAR and records served_at
        $servedResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderOne->id}/mark-served");

        $servedResponse->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        $freshOrderOne = Order::findOrFail($orderOne->id);
        $this->assertSame(OrderStatus::SelesaiDiantar, $freshOrderOne->status);
        $this->assertNotNull($freshOrderOne->served_at);
        $this->assertSame('Sari', $freshOrderOne->cashier_name_snapshot);

        // Second mark-served on already served order must fail with 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderOne->id}/mark-served")
            ->assertStatus(422)
            ->assertJsonValidationErrors('order');

        // Customer receipt still works when order is SELESAI_DIANTAR
        $this->actingAs($cashier)
            ->getJson("/kasir/orders/{$orderOne->id}/customer-receipt")
            ->assertOk();

        // Fallback: Bluetooth printer failure should not block marking a DIBAYAR order as served
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderTwo->id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);
    }

    public function test_cashier_can_toggle_menu_availability_but_cannot_edit_price(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();

        $category = MenuCategory::create([
            'name' => 'Makanan',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $activeMenu = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Soto Ayam',
            'harga' => 18000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $inactiveMenu = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Menu Lama',
            'harga' => 15000,
            'is_available' => true,
            'is_active' => false,
        ]);

        // Guest cannot toggle menu availability
        $this->patch("/kasir/menus/{$activeMenu->id}/toggle-availability")->assertRedirect('/login');

        // Cashier 1-click toggle flips is_available true -> false and ignores sneaky price/name/is_active fields
        $this->actingAs($cashier)
            ->patchJson("/kasir/menus/{$activeMenu->id}/toggle-availability", [
                'harga' => 1000,
                'name' => 'Harga Gratis',
                'is_active' => false,
                'is_available' => true,
            ])
            ->assertOk()
            ->assertJsonPath('menu_item.id', $activeMenu->id)
            ->assertJsonPath('menu_item.harga', 18000)
            ->assertJsonPath('menu_item.name', 'Soto Ayam')
            ->assertJsonPath('menu_item.is_available', false);

        $activeMenu->refresh();
        $this->assertFalse($activeMenu->is_available);
        $this->assertSame(18000, $activeMenu->harga);
        $this->assertSame('Soto Ayam', $activeMenu->name);
        $this->assertTrue($activeMenu->is_active);

        // Second toggle flips false -> true
        $this->actingAs($cashier)
            ->patchJson("/kasir/menus/{$activeMenu->id}/toggle-availability")
            ->assertOk()
            ->assertJsonPath('menu_item.is_available', true);

        $this->assertTrue($activeMenu->fresh()->is_available);

        // Inactive menu cannot be toggled by cashier
        $this->actingAs($cashier)
            ->patchJson("/kasir/menus/{$inactiveMenu->id}/toggle-availability")
            ->assertStatus(422)
            ->assertJsonValidationErrors('menu_item');

        // Cashier still gets 403 on owner menu update/delete routes
        $this->actingAs($cashier)
            ->put("/owner/menus/{$activeMenu->id}", [
                'menu_category_id' => $category->id,
                'name' => 'Soto Ayam Edit',
                'harga' => 1000,
            ])
            ->assertForbidden();

        $this->actingAs($cashier)
            ->delete("/owner/menus/{$activeMenu->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('menu_items', [
            'id' => $activeMenu->id,
            'harga' => 18000,
            'name' => 'Soto Ayam',
        ]);
    }

    public function test_owner_can_use_cashier_print_and_toggle_and_poll_returns_menu_availability(): void
    {
        $this->seed();

        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $table = DiningTable::where('kode_unik', 'takeaway')->firstOrFail();

        $category = MenuCategory::create([
            'name' => 'Camilan',
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $activeMenu = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Pisang Goreng',
            'harga' => 12000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $inactiveMenu = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Camilan Nonaktif',
            'harga' => 10000,
            'is_available' => true,
            'is_active' => false,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $paidOrder = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $activeMenu->id, 'quantity' => 1]],
                PaymentMethod::Cash,
                'Pembeli Bungkus'
            ),
            15000,
            'Owner Shift'
        );

        $this->actingAs($owner)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Owner Shift'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson("/kasir/orders/{$paidOrder->id}/print-kitchen")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);

        $this->actingAs($owner)
            ->postJson("/kasir/orders/{$paidOrder->id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        $this->actingAs($owner)
            ->patchJson("/kasir/menus/{$activeMenu->id}/toggle-availability")
            ->assertOk()
            ->assertJsonPath('menu_item.is_available', false);

        $pollResponse = $this->actingAs($owner)
            ->getJson('/kasir/poll');

        $pollResponse->assertOk()
            ->assertJsonPath("menu_availability.{$activeMenu->id}", false);

        $menuAvailability = $pollResponse->json('menu_availability');
        $this->assertIsArray($menuAvailability);
        $this->assertArrayNotHasKey($inactiveMenu->id, $menuAvailability);
    }
}
