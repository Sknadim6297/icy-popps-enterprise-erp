<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: Master data + Supplier & Purchase Order foundation.
 * Inventory stock tables are intentionally omitted (GRN phase).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('location')->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('flavors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sizes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('label')->nullable();
            $table->decimal('mrp_default', 12, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('packaging_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->unsignedInteger('base_pieces')->default(1);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_code', 64)->unique();
            $table->string('sku', 64)->unique();
            $table->string('name');
            $table->foreignId('flavor_id')->constrained();
            $table->foreignId('size_id')->constrained();
            $table->foreignId('category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->decimal('selling_price', 12, 2)->default(0);
            $table->decimal('mrp', 12, 2)->default(0);
            $table->decimal('purchase_rate', 12, 4)->default(0);
            $table->decimal('cost_per_piece', 12, 4)->default(0);
            $table->string('barcode')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('min_stock')->default(0);
            $table->unsignedInteger('max_stock')->nullable();
            $table->unsignedInteger('reorder_level')->default(0);
            $table->boolean('batch_tracking')->default(true);
            $table->boolean('expiry_tracking')->default(true);
            $table->unsignedInteger('pieces_per_packet')->default(36);
            $table->unsignedInteger('packets_per_box')->default(12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('mobile', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('gstin', 32)->nullable();
            $table->string('pan', 16)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->string('payment_terms')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_no')->nullable();
            $table->string('bank_ifsc')->nullable();
            $table->decimal('on_time_percent', 5, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('supplier_sku')->nullable();
            $table->decimal('rate_per_piece', 12, 4);
            $table->decimal('rate_per_packet', 12, 4)->nullable();
            $table->decimal('rate_per_box', 12, 4)->nullable();
            $table->unsignedInteger('pieces_per_packet')->default(36);
            $table->unsignedInteger('packets_per_box')->default(12);
            $table->unsignedInteger('min_order_qty')->default(1);
            $table->string('order_unit', 16)->default('pcs');
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->date('effective_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['supplier_id', 'product_id', 'effective_date'], 'supplier_product_effective_unique');
        });

        Schema::create('supplier_price_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_product_id')->constrained()->cascadeOnDelete();
            $table->decimal('rate_per_piece', 12, 4);
            $table->decimal('rate_per_packet', 12, 4)->nullable();
            $table->decimal('rate_per_box', 12, 4)->nullable();
            $table->unsignedInteger('pieces_per_packet');
            $table->unsignedInteger('packets_per_box');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 64)->unique();
            $table->date('order_date');
            $table->foreignId('supplier_id')->constrained();
            $table->date('expected_delivery_date')->nullable();
            $table->foreignId('warehouse_id')->constrained();
            $table->string('payment_terms')->nullable();
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('transport_charges', 14, 2)->default(0);
            $table->decimal('other_charges', 14, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->unsignedBigInteger('total_pieces')->default(0);
            $table->string('status', 32)->default('draft')->index();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->text('remarks')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('flavor_id')->constrained();
            $table->foreignId('size_id')->constrained();
            $table->string('product_name');
            $table->string('flavor_name');
            $table->string('size_name');
            $table->string('sku');
            $table->unsignedInteger('qty_boxes')->default(0);
            $table->unsignedInteger('qty_packets')->default(0);
            $table->unsignedInteger('qty_pieces')->default(0);
            $table->unsignedBigInteger('total_pieces');
            $table->unsignedInteger('pieces_per_packet_snapshot');
            $table->unsignedInteger('packets_per_box_snapshot');
            $table->string('order_unit', 16)->default('pcs');
            $table->decimal('unit_rate', 12, 4);
            $table->decimal('line_discount', 14, 2)->default(0);
            $table->decimal('line_total', 14, 2);
            $table->unsignedInteger('received_pieces')->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 64);
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->string('module', 64)->nullable();
            $table->text('message');
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('branch_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'user_id']);
        });

        Schema::create('warehouse_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['warehouse_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_user');
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('purchase_order_status_histories');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('supplier_price_histories');
        Schema::dropIfExists('supplier_products');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('packaging_units');
        Schema::dropIfExists('sizes');
        Schema::dropIfExists('flavors');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
