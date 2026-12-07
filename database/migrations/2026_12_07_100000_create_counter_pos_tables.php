<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('frozen_dispatches', function (Blueprint $table) {
            $table->foreignId('freezing_batch_id')->nullable()->after('franchise_id')->constrained('freezing_batches')->restrictOnDelete();
            $table->string('batch_number', 64)->nullable()->after('freezing_batch_id');
            $table->string('source_batch_code', 64)->nullable()->after('batch_number');
            $table->date('expiry_date')->nullable()->after('freezing_batch_id');
        });

        Schema::create('counters', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            $table->string('operator_name', 120);
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('location', 180)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['warehouse_id', 'is_active']);
        });

        Schema::create('pos_counter_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counter_id')->constrained()->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('operator_name', 120);
            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('expected_cash', 14, 2)->nullable();
            $table->decimal('expected_upi', 14, 2)->nullable();
            $table->decimal('expected_card', 14, 2)->nullable();
            $table->decimal('cash_counted', 14, 2)->nullable();
            $table->decimal('upi_counted', 14, 2)->nullable();
            $table->decimal('card_counted', 14, 2)->nullable();
            $table->decimal('cash_variance', 14, 2)->nullable();
            $table->decimal('upi_variance', 14, 2)->nullable();
            $table->decimal('card_variance', 14, 2)->nullable();
            $table->string('status', 16)->default('open');
            $table->string('open_idempotency_key', 64)->unique();
            $table->string('open_payload_hash', 64);
            $table->string('close_idempotency_key', 64)->nullable()->unique();
            $table->string('close_payload_hash', 64)->nullable();
            $table->string('variance_reason', 500)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['counter_id', 'status']);
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 48)->unique();
            $table->foreignId('counter_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->constrained('pos_counter_shifts')->restrictOnDelete();
            $table->foreignId('sold_by')->constrained('users')->restrictOnDelete();
            $table->string('operator_name', 120);
            $table->timestamp('sold_at');
            $table->decimal('subtotal', 14, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2);
            $table->decimal('cash_received', 14, 2)->nullable();
            $table->decimal('change_given', 14, 2)->default(0);
            $table->string('payment_method', 16);
            $table->string('payment_reference', 120)->nullable();
            $table->decimal('cogs_amount', 14, 2);
            $table->decimal('gross_profit', 14, 2);
            $table->string('discount_approval_status', 16)->default('not_required');
            $table->foreignId('discount_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('discount_approved_at')->nullable();
            $table->string('status', 16)->default('completed');
            $table->string('idempotency_key', 64)->unique();
            $table->string('payload_hash', 64);
            $table->timestamps();
            $table->index(['counter_id', 'sold_at']);
            $table->index(['payment_method', 'status']);
        });

        Schema::create('pos_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('frozen_zone_stock_id')->constrained('frozen_zone_stock')->restrictOnDelete();
            $table->string('product_code', 64)->nullable();
            $table->string('product_name', 160);
            $table->string('flavor_name', 100);
            $table->string('size_name', 60);
            $table->string('unit_code', 16);
            $table->unsignedInteger('pieces_per_unit');
            $table->unsignedInteger('quantity_units');
            $table->unsignedInteger('quantity_pcs');
            $table->decimal('unit_price', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('cogs_amount', 14, 2);
            $table->decimal('gross_profit', 14, 2);
            $table->timestamps();
            $table->index(['pos_sale_id', 'product_id']);
        });

        Schema::create('pos_sale_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('freezing_batch_id')->nullable()->constrained('freezing_batches')->restrictOnDelete();
            $table->string('batch_number', 64);
            $table->string('source_batch_code', 64)->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('qty_pcs');
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('total_cost', 14, 2);
            $table->timestamps();
        });

        Schema::create('pos_sale_returns', function (Blueprint $table) {
            $table->id();
            $table->string('return_number', 48)->unique();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('processed_by')->constrained('users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->string('refund_method', 16);
            $table->decimal('refund_amount', 14, 2);
            $table->string('status', 16)->default('completed');
            $table->string('idempotency_key', 64)->unique();
            $table->string('payload_hash', 64);
            $table->timestamp('processed_at');
            $table->timestamps();
        });

        Schema::create('pos_sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_sale_return_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_sale_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_sale_allocation_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('qty_pcs');
            $table->decimal('refund_amount', 14, 2);
            $table->boolean('quality_approved')->default(false);
            $table->unsignedInteger('restocked_pcs')->default(0);
            $table->timestamps();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_return_items');
        Schema::dropIfExists('pos_sale_returns');
        Schema::dropIfExists('pos_sale_allocations');
        Schema::dropIfExists('pos_sale_items');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('pos_counter_shifts');
        Schema::dropIfExists('counters');
        Schema::table('frozen_dispatches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('freezing_batch_id');
            $table->dropColumn(['batch_number', 'source_batch_code', 'expiry_date']);
        });
    }
};