<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6: Cart & Field Sales — cart masters, stock layers, shifts, sales, operations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            $table->string('vid', 40)->unique();
            $table->string('name');
            $table->string('cart_type', 32)->default('FIELD');
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('route_zone')->nullable();
            $table->string('operating_location')->nullable();
            $table->unsignedInteger('capacity_pcs')->default(432);
            $table->string('operator_name')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->date('registered_on')->nullable();
            $table->string('status', 24)->default('active'); // active | inactive | maintenance
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'status']);
        });

        Schema::create('cart_stock_layers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('frozen_zone_stock_id')->nullable()->constrained('frozen_zone_stock')->nullOnDelete();
            $table->foreignId('freezing_batch_id')->nullable()->constrained('freezing_batches')->nullOnDelete();
            $table->string('zone_code', 64);
            $table->string('flavor_name');
            $table->string('size_name');
            $table->unsignedInteger('qty_pcs')->default(0);
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('mrp', 12, 2)->default(0);
            $table->decimal('selling_price', 12, 2)->default(0);
            $table->date('expiry_date')->nullable();
            $table->string('source_batch_code', 80)->nullable();
            $table->string('freezing_batch_number', 40)->nullable();
            $table->unsignedInteger('pieces_per_packet_snapshot')->default(36);
            $table->unsignedInteger('packets_per_box_snapshot')->default(12);
            $table->timestamps();
            $table->index(['cart_id', 'product_id']);
            $table->index(['cart_id', 'expiry_date']);
        });

        Schema::create('cart_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('shift_number', 40)->unique();
            $table->foreignId('cart_id')->constrained('carts')->restrictOnDelete();
            $table->date('shift_date');
            $table->string('shift_type', 16)->default('MORNING'); // MORNING | EVENING
            $table->string('operator_name');
            $table->string('route_zone')->nullable();
            $table->string('dispatch_time', 8)->nullable();
            $table->decimal('opening_cash', 14, 2)->default(0);
            $table->decimal('cash_brought', 14, 2)->default(0);
            $table->decimal('bank_credited', 14, 2)->default(0);
            $table->unsignedInteger('opening_stock_pcs')->default(0);
            $table->unsignedInteger('allocated_pcs')->default(0);
            $table->unsignedInteger('sold_pcs')->default(0);
            $table->unsignedInteger('returned_pcs')->default(0);
            $table->unsignedInteger('melt_pcs')->default(0);
            $table->unsignedInteger('missing_pcs')->default(0);
            $table->unsignedInteger('closing_stock_pcs')->default(0);
            $table->unsignedInteger('physical_closing_pcs')->nullable();
            $table->decimal('sale_amount', 14, 2)->default(0);
            $table->decimal('cash_sale_amount', 14, 2)->default(0);
            $table->decimal('upi_sale_amount', 14, 2)->default(0);
            $table->decimal('cogs_amount', 14, 2)->default(0);
            $table->decimal('loss_value', 14, 2)->default(0);
            $table->decimal('cash_variance', 14, 2)->default(0);
            $table->string('status', 24)->default('open'); // open | settled
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->string('settle_idempotency_key', 64)->nullable()->unique();
            $table->text('remarks')->nullable();
            $table->timestamps();
            // One open shift per cart enforced in CartFieldSalesService (MySQL has no partial unique).
            $table->index(['cart_id', 'status']);
            $table->index(['cart_id', 'shift_date', 'shift_type']);
        });

        Schema::create('cart_sales', function (Blueprint $table) {
            $table->id();
            $table->string('sale_number', 40)->unique();
            $table->foreignId('cart_id')->constrained('carts')->restrictOnDelete();
            $table->foreignId('cart_shift_id')->constrained('cart_shifts')->restrictOnDelete();
            $table->foreignId('cart_stock_layer_id')->nullable()->constrained('cart_stock_layers')->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->unsignedInteger('qty_pcs');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('sale_amount', 14, 2);
            $table->string('payment_mode', 16); // CASH | UPI | OTHER
            $table->decimal('unit_cost', 14, 4);
            $table->decimal('cogs_amount', 14, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['cart_shift_id', 'payment_mode']);
        });

        Schema::create('cart_stock_operations', function (Blueprint $table) {
            $table->id();
            $table->string('operation_number', 40)->unique();
            $table->string('operation_type', 32); // ALLOCATE | RETURN | MELT | DAMAGE | MISSING | TRANSFER
            $table->foreignId('cart_id')->constrained('carts')->restrictOnDelete();
            $table->foreignId('cart_shift_id')->nullable()->constrained('cart_shifts')->nullOnDelete();
            $table->foreignId('destination_cart_id')->nullable()->constrained('carts')->nullOnDelete();
            $table->foreignId('frozen_zone_stock_id')->nullable()->constrained('frozen_zone_stock')->nullOnDelete();
            $table->foreignId('cart_stock_layer_id')->nullable()->constrained('cart_stock_layers')->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('zone_code', 64)->nullable();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->integer('qty_pcs');
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 64)->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['operation_type', 'cart_id']);
        });

        Schema::table('frozen_dispatches', function (Blueprint $table) {
            $table->foreignId('cart_id')->nullable()->after('franchise_id')->constrained('carts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('frozen_dispatches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cart_id');
        });
        Schema::dropIfExists('cart_stock_operations');
        Schema::dropIfExists('cart_sales');
        Schema::dropIfExists('cart_shifts');
        Schema::dropIfExists('cart_stock_layers');
        Schema::dropIfExists('carts');
    }
};
