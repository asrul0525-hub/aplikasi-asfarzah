<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Cashier\CashierClosingController;
use App\Http\Controllers\Cashier\CashierDutyController;
use App\Http\Controllers\Cashier\CashierExpenseController;
use App\Http\Controllers\Cashier\CashierManualOrderController;
use App\Http\Controllers\Cashier\CashierMenuAvailabilityController;
use App\Http\Controllers\Cashier\CashierPrintController;
use App\Http\Controllers\Cashier\CashierQueueController;
use App\Http\Controllers\Cashier\CashierRefundController;
use App\Http\Controllers\Customer\CustomerOrderController;
use App\Http\Controllers\Customer\OrderStatusController;
use App\Http\Controllers\Owner\DiningTableController;
use App\Http\Controllers\Owner\MenuCategoryController;
use App\Http\Controllers\Owner\MenuItemController;
use App\Http\Controllers\Owner\OwnerAccountController;
use App\Http\Controllers\Owner\OwnerAuditController;
use App\Http\Controllers\Owner\OwnerDashboardController;
use App\Http\Controllers\Owner\OwnerExpenseController;
use App\Http\Controllers\Owner\OwnerRefundController;
use App\Http\Controllers\Owner\SettingsController;
use App\Http\Controllers\Webhooks\MidtransWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (Request $request) => redirect(AuthenticatedSessionController::resolveEntryPath($request)));

Route::get('/order/meja/{kode}', [CustomerOrderController::class, 'showTable'])->name('customer.order.table');
Route::get('/order/takeaway', [CustomerOrderController::class, 'showTakeaway'])->name('customer.order.takeaway');
Route::post('/order/checkout', [CustomerOrderController::class, 'checkout'])
    ->middleware('throttle:30,1')
    ->name('customer.order.checkout');

Route::get('/pesanan/{token}', [OrderStatusController::class, 'show'])->name('customer.order.status');
Route::get('/pesanan/{token}/status', [OrderStatusController::class, 'poll'])->name('customer.order.status.poll');
Route::post('/pesanan/{token}/confirm-received', [OrderStatusController::class, 'confirmReceived'])->name('customer.order.confirm-received');
Route::post('/pesanan/{token}/flag-delayed', [OrderStatusController::class, 'flagDelayed'])->name('customer.order.flag-delayed');

Route::post('/webhooks/midtrans', [MidtransWebhookController::class, 'handle'])->name('webhooks.midtrans');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::middleware('role.cashier_or_owner')
        ->prefix('kasir')
        ->name('cashier.')
        ->group(function () {
            Route::get('/', [CashierQueueController::class, 'index'])->name('dashboard');
            Route::get('/poll', [CashierQueueController::class, 'poll'])->name('poll');
            Route::post('/duty-name', [CashierDutyController::class, 'store'])->name('duty-name.store');
            Route::post('/orders/{order}/confirm-cash', [CashierManualOrderController::class, 'confirmCash'])->name('orders.confirm-cash');
            Route::post('/orders/{order}/fallback-non-cash', [CashierManualOrderController::class, 'confirmFallbackNonCash'])->name('orders.fallback-non-cash');
            Route::post('/orders/{order}/print-kitchen', [CashierPrintController::class, 'printKitchen'])->name('orders.print-kitchen');
            Route::post('/orders/{order}/reprint-kitchen', [CashierPrintController::class, 'reprintKitchen'])->name('orders.reprint-kitchen');
            Route::get('/orders/{order}/customer-receipt', [CashierPrintController::class, 'customerReceipt'])->name('orders.customer-receipt');
            Route::post('/orders/{order}/mark-served', [CashierPrintController::class, 'markServed'])->name('orders.mark-served');
            Route::post('/orders/{order}/refund', [CashierRefundController::class, 'store'])->name('orders.refund');
            Route::post('/manual-orders', [CashierManualOrderController::class, 'store'])->name('manual-orders.store');
            Route::patch('/menus/{menuItem}/toggle-availability', [CashierMenuAvailabilityController::class, 'toggle'])->name('menus.toggle-availability');
            Route::get('/expenses', [CashierExpenseController::class, 'index'])->name('expenses.index');
            Route::post('/expenses', [CashierExpenseController::class, 'store'])->name('expenses.store');
            Route::get('/closing', [CashierClosingController::class, 'index'])->name('closing.index');
            Route::post('/closing', [CashierClosingController::class, 'store'])->name('closing.store');
        });

    Route::middleware('role.owner')
        ->prefix('owner')
        ->name('owner.')
        ->group(function () {
            Route::get('/dashboard', [OwnerDashboardController::class, 'index'])->name('dashboard');
            Route::get('/exports', [OwnerDashboardController::class, 'export'])->name('exports');

            Route::get('/expenses', [OwnerExpenseController::class, 'index'])->name('expenses.index');
            Route::post('/expenses', [OwnerExpenseController::class, 'store'])->name('expenses.store');
            Route::delete('/expenses/{expense}', [OwnerExpenseController::class, 'destroy'])->name('expenses.destroy');
            Route::post('/expense-categories', [OwnerExpenseController::class, 'storeCategory'])->name('expense-categories.store');
            Route::patch('/expense-categories/{expenseCategory}/toggle', [OwnerExpenseController::class, 'toggleCategory'])->name('expense-categories.toggle');

            Route::get('/refunds', [OwnerRefundController::class, 'index'])->name('refunds.index');
            Route::patch('/refunds/{orderRefund}/mark-transferred', [OwnerRefundController::class, 'markTransferred'])->name('refunds.mark-transferred');

            Route::get('/audit-logs', [OwnerAuditController::class, 'index'])->name('audit-logs.index');

            Route::get('/accounts', [OwnerAccountController::class, 'index'])->name('accounts.index');
            Route::put('/accounts/{user}/password', [OwnerAccountController::class, 'updatePassword'])->name('accounts.password.update');

            Route::get('/menus', [MenuItemController::class, 'index'])->name('menus.index');
            Route::post('/categories', [MenuCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categories/{menuCategory}', [MenuCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categories/{menuCategory}', [MenuCategoryController::class, 'destroy'])->name('categories.destroy');

            Route::post('/menus', [MenuItemController::class, 'store'])->name('menus.store');
            Route::put('/menus/{menuItem}', [MenuItemController::class, 'update'])->name('menus.update');
            Route::patch('/menus/{menuItem}/availability', [MenuItemController::class, 'toggleAvailability'])->name('menus.toggle-availability');
            Route::delete('/menus/{menuItem}', [MenuItemController::class, 'destroy'])->name('menus.destroy');

            Route::get('/tables', [DiningTableController::class, 'index'])->name('tables.index');
            Route::get('/tables/qr-sheet', [DiningTableController::class, 'qrSheet'])->name('tables.qr-sheet');
            Route::post('/tables', [DiningTableController::class, 'store'])->name('tables.store');
            Route::put('/tables/{diningTable}', [DiningTableController::class, 'update'])->name('tables.update');
            Route::delete('/tables/{diningTable}', [DiningTableController::class, 'destroy'])->name('tables.destroy');
            Route::get('/tables/{diningTable}/qr-svg', [DiningTableController::class, 'downloadSvg'])->name('tables.qr-svg');

            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
        });
});
