<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('cashier_duty_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('cashier_name');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->string('kode_unik', 64)->unique();
            $table->string('nama');
            $table->string('tipe', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_category_id')->constrained('menu_categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('harga');
            $table->string('image_path')->nullable();
            $table->boolean('is_available')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_code', 64)->unique();
            $table->string('public_token', 64)->unique();
            $table->string('order_type', 32);
            $table->foreignId('dining_table_id')->constrained('dining_tables');
            $table->string('customer_name')->nullable();
            $table->date('queue_date')->nullable();
            $table->unsignedInteger('queue_number')->nullable();
            $table->string('status', 32)->index();
            $table->unsignedBigInteger('total_amount');
            $table->unsignedBigInteger('refunded_amount')->default(0);
            $table->string('cashier_name_snapshot')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->timestamp('customer_delayed_flag_at')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamps();

            $table->unique(['queue_date', 'queue_number']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained('menu_items')->nullOnDelete();
            $table->string('menu_name_snapshot');
            $table->unsignedBigInteger('unit_price_snapshot');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('cancelled_quantity')->default(0);
            $table->unsignedBigInteger('subtotal');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('method', 32);
            $table->string('fallback_channel')->nullable();
            $table->string('status', 32)->index();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('cash_received')->nullable();
            $table->unsignedBigInteger('change_amount')->nullable();
            $table->string('gateway_reference')->nullable()->index();
            $table->text('qr_url')->nullable();
            $table->text('qr_string')->nullable();
            $table->json('gateway_payload')->nullable();
            $table->string('cashier_name_snapshot')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('refund_type', 32);
            $table->string('refund_method', 32);
            $table->unsignedBigInteger('refund_amount');
            $table->text('reason');
            $table->string('cashier_name_snapshot');
            $table->string('owner_transfer_status', 32)->nullable();
            $table->timestamp('transferred_at')->nullable();
            $table->foreignId('transferred_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_refund_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_refund_id')->constrained('order_refunds')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->unsignedInteger('cancelled_quantity');
            $table->unsignedBigInteger('refund_amount');
            $table->timestamps();
        });

        Schema::create('daily_queue_counters', function (Blueprint $table) {
            $table->date('queue_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('cashier_closings', function (Blueprint $table) {
            $table->id();
            $table->date('closing_date')->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->string('cashier_name_snapshot');
            $table->unsignedBigInteger('opening_cash')->default(0);
            $table->unsignedBigInteger('expected_cash_sales')->default(0);
            $table->unsignedBigInteger('expected_qris_midtrans_total')->default(0);
            $table->unsignedBigInteger('expected_manual_non_cash_total')->default(0);
            $table->unsignedBigInteger('total_cash_drawer_refunds')->default(0);
            $table->unsignedBigInteger('total_cash_drawer_expenses')->default(0);
            $table->bigInteger('expected_cash_total')->default(0);
            $table->unsignedBigInteger('actual_cash_counted');
            $table->bigInteger('difference_amount');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('expense_date')->index();
            $table->foreignId('expense_category_id')->constrained('expense_categories');
            $table->string('source', 32)->index();
            $table->string('description');
            $table->unsignedBigInteger('amount');
            $table->string('receipt_image_path')->nullable();
            $table->string('cashier_name_snapshot')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('order_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('action', 64)->index();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cashier_name_snapshot')->nullable();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('order_audit_logs');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('cashier_closings');
        Schema::dropIfExists('daily_queue_counters');
        Schema::dropIfExists('order_refund_items');
        Schema::dropIfExists('order_refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menu_categories');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('cashier_duty_logs');
    }
};
