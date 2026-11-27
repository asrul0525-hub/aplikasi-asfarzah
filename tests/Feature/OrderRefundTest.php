<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\OwnerTransferStatus;
use App\Enums\PaymentMethod;
use App\Enums\RefundMethod;
use App\Enums\RefundType;
use App\Enums\TableType;
use App\Enums\UserRole;
use App\Models\DiningTable;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderAuditLog;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Models\OrderRefundItem;
use App\Models\User;
use App\Services\CashierPaymentService;
use App\Services\OrderCreationService;
use App\Services\OrderRefundService;
use App\Services\ThermalReceiptFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrderRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_refund_updates_cancelled_qty_and_keeps_order_active(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::create([
            'kode_unik' => 'meja-07',
            'nama' => 'Meja 07',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'harga' => 20000,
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

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $order = $orderCreationService->createOrder(
            $table,
            [
                ['menu_item_id' => $nasiGoreng->id, 'quantity' => 2],
                ['menu_item_id' => $esTeh->id, 'quantity' => 1],
            ],
            PaymentMethod::Cash,
            'Budi'
        );

        $paidOrder = $cashierPaymentService->confirmCashPayment($order, 50000, 'Sari');
        $this->assertSame(45000, $paidOrder->total_amount);

        /** @var OrderItem $nasiItem */
        $nasiItem = $paidOrder->items->firstWhere('menu_item_id', $nasiGoreng->id);
        /** @var OrderItem $teaItem */
        $teaItem = $paidOrder->items->firstWhere('menu_item_id', $esTeh->id);

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        $response = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [
                    ['order_item_id' => $nasiItem->id, 'quantity' => 1],
                ],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Stok habis',
            ]);

        $response->assertOk()
            ->assertJsonPath('order.id', $paidOrder->id)
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.total_amount', 45000)
            ->assertJsonPath('order.refunded_amount', 20000)
            ->assertJsonPath('order.net_amount', 25000)
            ->assertJsonPath('order.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('refund.refund_type', RefundType::Partial->value)
            ->assertJsonPath('refund.refund_method', RefundMethod::CashDrawer->value)
            ->assertJsonPath('refund.refund_amount', 20000)
            ->assertJsonPath('refund.reason', 'Stok habis')
            ->assertJsonPath('refund.cashier_name_snapshot', 'Rina')
            ->assertJsonPath('refund.owner_transfer_status', null)
            ->assertJsonPath('refund.items.0.order_item_id', $nasiItem->id)
            ->assertJsonPath('refund.items.0.cancelled_quantity', 1)
            ->assertJsonPath('refund.items.0.refund_amount', 20000)
            ->assertJsonPath('kitchen_correction', null);

        $paidOrder->refresh();
        $nasiItem->refresh();
        $teaItem->refresh();

        $this->assertSame(OrderStatus::Dibayar, $paidOrder->status);
        $this->assertSame(20000, $paidOrder->refunded_amount);
        $this->assertSame('Rina', $paidOrder->cashier_name_snapshot);
        $this->assertSame(1, $nasiItem->cancelled_quantity);
        $this->assertSame(0, $teaItem->cancelled_quantity);

        $refund = OrderRefund::query()->where('order_id', $paidOrder->id)->firstOrFail();
        $this->assertSame(RefundType::Partial, $refund->refund_type);
        $this->assertSame(RefundMethod::CashDrawer, $refund->refund_method);
        $this->assertNull($refund->owner_transfer_status);
        $this->assertSame('Rina', $refund->cashier_name_snapshot);
        $this->assertSame(20000, $refund->refund_amount);

        $refundItem = OrderRefundItem::query()->where('order_refund_id', $refund->id)->firstOrFail();
        $this->assertSame($nasiItem->id, $refundItem->order_item_id);
        $this->assertSame(1, $refundItem->cancelled_quantity);
        $this->assertSame(20000, $refundItem->refund_amount);

        $auditLog = OrderAuditLog::query()
            ->where('order_id', $paidOrder->id)
            ->where('action', 'order_refunded_partial')
            ->first();
        $this->assertNotNull($auditLog);
        $this->assertSame('Rina', $auditLog->cashier_name_snapshot);
        $this->assertSame('Stok habis', $auditLog->reason);
        $this->assertSame($cashier->id, $auditLog->actor_user_id);

        // Public order status poll exposes partial refund without leaking internal cashier snapshot
        $statusResponse = $this->getJson("/pesanan/{$paidOrder->public_token}/status");
        $statusResponse->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibayar->value)
            ->assertJsonPath('order.refunded_amount', 20000)
            ->assertJsonPath('order.net_amount', 25000)
            ->assertJsonPath('order.items.0.cancelled_quantity', 1)
            ->assertJsonPath('order.items.0.active_quantity', 1)
            ->assertJsonPath('order.refunds.0.id', $refund->id)
            ->assertJsonPath('order.refunds.0.refund_type', RefundType::Partial->value)
            ->assertJsonPath('order.refunds.0.refund_method', RefundMethod::CashDrawer->value)
            ->assertJsonPath('order.refunds.0.refund_amount', 20000)
            ->assertJsonPath('order.refunds.0.reason', 'Stok habis')
            ->assertJsonMissingPath('order.refunds.0.cashier_name_snapshot')
            ->assertJsonMissingPath('order.refunds.0.transferred_by_user_id')
            ->assertJsonMissingPath('order.cashier_name_snapshot');

        $this->get("/pesanan/{$paidOrder->public_token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Customer/OrderStatus')
                ->where('order.refunded_amount', 20000)
                ->where('order.net_amount', 25000)
                ->has('order.refunds', 1)
                ->missing('order.refunds.0.cashier_name_snapshot')
                ->missing('order.refunds.0.transferred_by_user_id')
            );
    }

    public function test_full_refund_transitions_order_to_dibatalkan_and_supports_owner_transfer(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $owner = User::where('role', UserRole::Owner)->firstOrFail();

        $table = DiningTable::create([
            'kode_unik' => 'meja-08',
            'nama' => 'Meja 08',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'harga' => 20000,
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

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        // Scenario A: Partial refund first, then cancel remaining items via owner_transfer -> full cancellation
        $orderA = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [
                    ['menu_item_id' => $nasiGoreng->id, 'quantity' => 2],
                    ['menu_item_id' => $esTeh->id, 'quantity' => 1],
                ],
                PaymentMethod::Cash,
                'Andi'
            ),
            50000,
            'Rina'
        );

        /** @var OrderItem $nasiA */
        $nasiA = $orderA->items->firstWhere('menu_item_id', $nasiGoreng->id);
        /** @var OrderItem $teaA */
        $teaA = $orderA->items->firstWhere('menu_item_id', $esTeh->id);

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderA->id}/refund", [
                'items' => [['order_item_id' => $nasiA->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Kurang 1 porsi',
            ])
            ->assertOk();

        $fullFromRemainingResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$orderA->id}/refund", [
                'items' => [
                    ['order_item_id' => $nasiA->id, 'quantity' => 1],
                    ['order_item_id' => $teaA->id, 'quantity' => 1],
                ],
                'refund_method' => RefundMethod::OwnerTransfer->value,
                'reason' => 'Pelanggan batal semua sisa pesanan',
            ]);

        $fullFromRemainingResponse->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibatalkan->value)
            ->assertJsonPath('order.total_amount', 45000)
            ->assertJsonPath('order.refunded_amount', 45000)
            ->assertJsonPath('order.net_amount', 0)
            ->assertJsonPath('refund.refund_type', RefundType::Full->value)
            ->assertJsonPath('refund.refund_method', RefundMethod::OwnerTransfer->value)
            ->assertJsonPath('refund.refund_amount', 25000)
            ->assertJsonPath('refund.owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->assertJsonPath('kitchen_correction', null);

        $orderA->refresh();
        $nasiA->refresh();
        $teaA->refresh();

        $this->assertSame(OrderStatus::Dibatalkan, $orderA->status);
        $this->assertSame(45000, $orderA->refunded_amount);
        $this->assertSame($orderA->total_amount, $orderA->refunded_amount);
        $this->assertSame($nasiA->quantity, $nasiA->cancelled_quantity);
        $this->assertSame($teaA->quantity, $teaA->cancelled_quantity);
        $this->assertDatabaseHas('orders', ['id' => $orderA->id, 'status' => OrderStatus::Dibatalkan->value]);

        $latestRefundA = OrderRefund::query()->where('order_id', $orderA->id)->latest('id')->firstOrFail();
        $this->assertSame(RefundType::Full, $latestRefundA->refund_type);
        $this->assertSame(RefundMethod::OwnerTransfer, $latestRefundA->refund_method);
        $this->assertSame(OwnerTransferStatus::Pending, $latestRefundA->owner_transfer_status);
        $this->assertNull($latestRefundA->transferred_at);
        $this->assertNull($latestRefundA->transferred_by_user_id);

        $this->assertDatabaseHas('order_audit_logs', [
            'order_id' => $orderA->id,
            'action' => 'order_refunded_full',
            'cashier_name_snapshot' => 'Rina',
            'reason' => 'Pelanggan batal semua sisa pesanan',
        ]);

        // Public status poll shows DIBATALKAN and owner transfer pending badge without cashier_name_snapshot
        $this->getJson("/pesanan/{$orderA->public_token}/status")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibatalkan->value)
            ->assertJsonPath('order.refunded_amount', 45000)
            ->assertJsonPath('order.net_amount', 0)
            ->assertJsonPath('order.refunds.1.refund_type', RefundType::Full->value)
            ->assertJsonPath('order.refunds.1.refund_method', RefundMethod::OwnerTransfer->value)
            ->assertJsonPath('order.refunds.1.owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->assertJsonMissingPath('order.refunds.1.cashier_name_snapshot');

        // Scenario B: Direct full refund from start (also verifying Owner access via role.cashier_or_owner)
        $orderB = $cashierPaymentService->confirmFallbackNonCash(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
                PaymentMethod::QrisMidtrans,
                'Citra'
            ),
            'Transfer BCA',
            'Owner Shift'
        );

        /** @var OrderItem $nasiB */
        $nasiB = $orderB->items->firstOrFail();

        $this->actingAs($owner)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Owner Shift'])
            ->assertOk();

        $this->actingAs($owner)
            ->postJson("/kasir/orders/{$orderB->id}/refund", [
                'items' => [['order_item_id' => $nasiB->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::OwnerTransfer->value,
                'reason' => 'Batal penuh langsung',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibatalkan->value)
            ->assertJsonPath('order.refunded_amount', 20000)
            ->assertJsonPath('refund.refund_type', RefundType::Full->value)
            ->assertJsonPath('refund.owner_transfer_status', OwnerTransferStatus::Pending->value);

        $this->assertDatabaseHas('orders', ['id' => $orderB->id, 'status' => OrderStatus::Dibatalkan->value]);
    }

    public function test_partial_refund_rejects_quantity_exceeding_remaining_items_or_missing_reason(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::create([
            'kode_unik' => 'meja-09',
            'nama' => 'Meja 09',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $nasiGoreng = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Nasi Goreng',
            'harga' => 20000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);
        /** @var OrderRefundService $refundService */
        $refundService = app(OrderRefundService::class);

        $paidOrder = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $nasiGoreng->id, 'quantity' => 2]],
                PaymentMethod::Cash,
                'Doni'
            ),
            40000,
            'Rina'
        );
        /** @var OrderItem $paidItem */
        $paidItem = $paidOrder->items->firstOrFail();

        $otherPaidOrder = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
                PaymentMethod::Cash,
                'Eko'
            ),
            20000,
            'Rina'
        );
        /** @var OrderItem $otherItem */
        $otherItem = $otherPaidOrder->items->firstOrFail();

        $awaitingQris = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Qris'
        );
        $awaitingCash = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
            PaymentMethod::Cash,
            'Tunai'
        );
        $expiredOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
            PaymentMethod::QrisMidtrans,
            'Expired'
        );
        $expiredOrder->forceFill(['status' => OrderStatus::Kedaluwarsa])->save();

        $cancelledOrder = $orderCreationService->createOrder(
            $table,
            [['menu_item_id' => $nasiGoreng->id, 'quantity' => 1]],
            PaymentMethod::Cash,
            'Batal'
        );
        $cancelledOrder->forceFill(['status' => OrderStatus::Dibatalkan])->save();

        // 1. Missing active duty cashier name -> 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $paidItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Stok habis',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cashier_name');

        // Set duty name for subsequent checks
        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // 2. Empty or whitespace-only reason -> 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $paidItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => '   ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        // 3. Invalid refund_method or empty items -> 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [],
                'refund_method' => 'invalid_method',
                'reason' => 'Salah metode',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items', 'refund_method']);

        // 4. Partially cancel 1 first, then try to cancel 2 (exceeding remaining 1) -> 422 without DB mutation
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $paidItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Kurangi 1',
            ])
            ->assertOk();

        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $paidItem->id, 'quantity' => 2]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Melebihi sisa',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $paidItem->id, 'quantity' => 3]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Batal qty 3 saat sisa 1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        // 5. Foreign order_item_id belonging to another order -> 422
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$paidOrder->id}/refund", [
                'items' => [['order_item_id' => $otherItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Item order lain',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');

        // 6. Non-paid order statuses -> 422
        foreach ([$awaitingQris, $awaitingCash, $expiredOrder, $cancelledOrder] as $ineligibleOrder) {
            /** @var OrderItem $ineligibleItem */
            $ineligibleItem = $ineligibleOrder->items->firstOrFail();

            $this->actingAs($cashier)
                ->postJson("/kasir/orders/{$ineligibleOrder->id}/refund", [
                    'items' => [['order_item_id' => $ineligibleItem->id, 'quantity' => 1]],
                    'refund_method' => RefundMethod::CashDrawer->value,
                    'reason' => 'Tidak boleh refund',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('order');
        }

        // 7. Direct service call rejects duplicate item lines summing over remaining & rejects fractional strings
        try {
            $refundService->refundOrder(
                $paidOrder,
                [
                    ['order_item_id' => $paidItem->id, 'quantity' => 1],
                    ['order_item_id' => $paidItem->id, 'quantity' => 1],
                ],
                RefundMethod::CashDrawer,
                'Duplikat item',
                'Rina',
                $cashier
            );
            $this->fail('Expected ValidationException for duplicate item lines exceeding remaining qty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        try {
            $refundService->refundOrder(
                $paidOrder,
                [['order_item_id' => $paidItem->id, 'quantity' => '1.5']],
                RefundMethod::CashDrawer,
                'Pecahan',
                'Rina',
                $cashier
            );
            $this->fail('Expected ValidationException for non-integer quantity.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        // Verify paidOrder did not mutate beyond the single valid partial refund
        $paidOrder->refresh();
        $paidItem->refresh();
        $this->assertSame(OrderStatus::Dibayar, $paidOrder->status);
        $this->assertSame(20000, $paidOrder->refunded_amount);
        $this->assertSame(1, $paidItem->cancelled_quantity);
        $this->assertSame(1, OrderRefund::query()->where('order_id', $paidOrder->id)->count());
    }

    public function test_refund_on_dicetak_dapur_order_returns_kitchen_correction_slip_for_partial_and_full(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::create([
            'kode_unik' => 'meja-10',
            'nama' => 'Meja 10',
            'tipe' => TableType::DineIn,
            'is_active' => true,
        ]);

        $category = MenuCategory::create([
            'name' => 'Utama',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $ayamBakar = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Ayam Bakar Madu',
            'harga' => 28000,
            'is_available' => true,
            'is_active' => true,
        ]);

        $jeruk = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Es Jeruk',
            'harga' => 8000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $order = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [
                    ['menu_item_id' => $ayamBakar->id, 'quantity' => 2],
                    ['menu_item_id' => $jeruk->id, 'quantity' => 1],
                ],
                PaymentMethod::Cash,
                'Fajar'
            ),
            70000,
            'Rina'
        );

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Print to kitchen -> status becomes DICETAK_DAPUR
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/print-kitchen")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value);

        /** @var OrderItem $ayamItem */
        $ayamItem = $order->items->firstWhere('menu_item_id', $ayamBakar->id);
        /** @var OrderItem $jerukItem */
        $jerukItem = $order->items->firstWhere('menu_item_id', $jeruk->id);

        // Partial refund on DICETAK_DAPUR keeps status DICETAK_DAPUR & returns kitchen_correction
        $partialResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/refund", [
                'items' => [['order_item_id' => $ayamItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Ayam sisa 1 porsi',
            ]);

        $partialResponse->assertOk()
            ->assertJsonPath('order.status', OrderStatus::DicetakDapur->value)
            ->assertJsonPath('order.refunded_amount', 28000)
            ->assertJsonPath('refund.refund_type', RefundType::Partial->value)
            ->assertJsonPath('kitchen_correction.ticket_type', 'cancellation_correction');

        $partialEscpos = (string) $partialResponse->json('kitchen_correction.escpos_payload');
        $partialBase64 = (string) $partialResponse->json('kitchen_correction.escpos_base64');
        $partialPreview = (string) $partialResponse->json('kitchen_correction.preview_text');

        $this->assertSame($partialEscpos, base64_decode($partialBase64, true));
        $this->assertStringContainsString('[KOREKSI / BATAL ITEM]', $partialPreview);
        $this->assertStringContainsString('- 1x Ayam Bakar Madu', $partialPreview);
        $this->assertStringContainsString('Ayam sisa 1 porsi', $partialPreview);

        foreach (explode("\n", ThermalReceiptFormatter::stripEscPos($partialEscpos)) as $line) {
            $this->assertLessThanOrEqual(32, mb_strlen($line, 'UTF-8'));
        }

        // Non-persisted property must not leak into model toArray()
        $refundModel = OrderRefund::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertArrayNotHasKey('requiresKitchenCorrection', $refundModel->toArray());

        // Full refund of remaining items on DICETAK_DAPUR transitions to DIBATALKAN & STILL returns kitchen_correction
        $fullResponse = $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/refund", [
                'items' => [
                    ['order_item_id' => $ayamItem->id, 'quantity' => 1],
                    ['order_item_id' => $jerukItem->id, 'quantity' => 1],
                ],
                'refund_method' => RefundMethod::OwnerTransfer->value,
                'reason' => 'Dapur padam darurat',
            ]);

        $fullResponse->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibatalkan->value)
            ->assertJsonPath('order.refunded_amount', 64000)
            ->assertJsonPath('order.net_amount', 0)
            ->assertJsonPath('refund.refund_type', RefundType::Full->value)
            ->assertJsonPath('refund.owner_transfer_status', OwnerTransferStatus::Pending->value)
            ->assertJsonPath('kitchen_correction.ticket_type', 'cancellation_correction');

        $fullPreview = (string) $fullResponse->json('kitchen_correction.preview_text');
        $this->assertStringContainsString('[KOREKSI / BATAL ITEM]', $fullPreview);
        $this->assertStringContainsString('- 1x Ayam Bakar Madu', $fullPreview);
        $this->assertStringContainsString('- 1x Es Jeruk', $fullPreview);
        $this->assertStringContainsString('Dapur padam darurat', $fullPreview);

        foreach (explode("\n", $fullPreview) as $line) {
            $this->assertLessThanOrEqual(32, mb_strlen($line, 'UTF-8'));
        }
    }

    public function test_selesai_diantar_order_can_be_refunded_and_guest_cannot_access(): void
    {
        $this->seed();

        $cashier = User::where('role', UserRole::Cashier)->firstOrFail();
        $table = DiningTable::where('kode_unik', 'takeaway')->firstOrFail();

        $category = MenuCategory::create([
            'name' => 'Minuman',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $kopi = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => 'Kopi Susu Gula Aren',
            'harga' => 15000,
            'is_available' => true,
            'is_active' => true,
        ]);

        /** @var OrderCreationService $orderCreationService */
        $orderCreationService = app(OrderCreationService::class);
        /** @var CashierPaymentService $cashierPaymentService */
        $cashierPaymentService = app(CashierPaymentService::class);

        $order = $cashierPaymentService->confirmCashPayment(
            $orderCreationService->createOrder(
                $table,
                [['menu_item_id' => $kopi->id, 'quantity' => 2]],
                PaymentMethod::Cash,
                'Gita'
            ),
            30000,
            'Rina'
        );

        /** @var OrderItem $kopiItem */
        $kopiItem = $order->items->firstOrFail();

        // Guest request must be blocked (401 JSON / redirect web)
        $this->postJson("/kasir/orders/{$order->id}/refund", [
            'items' => [['order_item_id' => $kopiItem->id, 'quantity' => 1]],
            'refund_method' => RefundMethod::CashDrawer->value,
            'reason' => 'Guest attempt',
        ])->assertUnauthorized();

        $this->post("/kasir/orders/{$order->id}/refund", [
            'items' => [['order_item_id' => $kopiItem->id, 'quantity' => 1]],
            'refund_method' => RefundMethod::CashDrawer->value,
            'reason' => 'Guest attempt',
        ])->assertRedirect('/login');

        $this->actingAs($cashier)
            ->postJson('/kasir/duty-name', ['cashier_name' => 'Rina'])
            ->assertOk();

        // Mark served -> SELESAI_DIANTAR
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/mark-served")
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value);

        // Partial refund on SELESAI_DIANTAR succeeds without kitchen_correction
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/refund", [
                'items' => [['order_item_id' => $kopiItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::CashDrawer->value,
                'reason' => 'Salah sajian 1 gelas',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::SelesaiDiantar->value)
            ->assertJsonPath('order.refunded_amount', 15000)
            ->assertJsonPath('order.net_amount', 15000)
            ->assertJsonPath('refund.refund_type', RefundType::Partial->value)
            ->assertJsonPath('kitchen_correction', null);

        // Full refund of remaining item on SELESAI_DIANTAR transitions to DIBATALKAN
        $this->actingAs($cashier)
            ->postJson("/kasir/orders/{$order->id}/refund", [
                'items' => [['order_item_id' => $kopiItem->id, 'quantity' => 1]],
                'refund_method' => RefundMethod::OwnerTransfer->value,
                'reason' => 'Refund penuh sisa gelas',
            ])
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Dibatalkan->value)
            ->assertJsonPath('order.refunded_amount', 30000)
            ->assertJsonPath('order.net_amount', 0)
            ->assertJsonPath('refund.refund_type', RefundType::Full->value)
            ->assertJsonPath('kitchen_correction', null);
    }
}
