<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: GRN receipts, liquid stock batches, stock movements, supplier claims.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grn_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 40)->unique();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->string('status', 32)->default('draft'); // draft | posted | cancelled
            $table->unsignedInteger('ordered_pcs');
            $table->unsignedInteger('previously_received_pcs')->default(0);
            $table->unsignedInteger('received_pcs');
            $table->unsignedInteger('damaged_pcs')->default(0);
            $table->unsignedInteger('accepted_pcs')->default(0); // received - damaged
            $table->unsignedInteger('stocked_pcs')->default(0); // enters available liquid
            $table->unsignedInteger('shortage_pcs')->default(0);
            $table->unsignedInteger('excess_pcs')->default(0);
            $table->unsignedInteger('excess_approved_pcs')->default(0);
            $table->string('batch_number', 80);
            $table->date('expiry_date');
            $table->unsignedInteger('pieces_per_packet_snapshot')->default(36);
            $table->unsignedInteger('packets_per_box_snapshot')->default(12);
            $table->decimal('unit_rate_snapshot', 14, 4);
            $table->decimal('accepted_value', 14, 2)->default(0);
            $table->decimal('claim_value', 14, 2)->default(0);
            $table->boolean('is_family_pack')->default(false);
            $table->string('destination_hint', 40)->nullable(); // UN-FREEZE for family pack
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'purchase_order_id']);
        });

        Schema::create('liquid_stock_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_code', 80);
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('grn_receipt_id')->nullable()->constrained('grn_receipts')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('available_pcs')->default(0);
            $table->unsignedInteger('held_pcs')->default(0); // excess pending approval
            $table->decimal('cost_per_piece', 14, 4);
            $table->unsignedInteger('pieces_per_packet_snapshot')->default(36);
            $table->unsignedInteger('packets_per_box_snapshot')->default(12);
            $table->string('status', 32)->default('available'); // available | held_excess | depleted
            $table->boolean('is_family_pack')->default(false);
            $table->string('destination_hint', 40)->nullable();
            $table->timestamps();
            $table->index(['warehouse_id', 'product_id']);
            $table->index(['batch_code', 'warehouse_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('movement_number', 40)->unique();
            $table->string('type', 40); // grn_in, excess_release, transfer_out, transfer_in, adjust_out, return_out
            $table->foreignId('liquid_stock_batch_id')->nullable()->constrained('liquid_stock_batches')->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_to_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->integer('qty_pcs'); // positive for in, negative for out at source
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->decimal('total_cost', 14, 2)->default(0);
            $table->nullableMorphs('reference');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            // No soft deletes — corrections use reversing movements
        });

        Schema::create('supplier_claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_number', 40)->unique();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grn_receipt_id')->nullable()->constrained('grn_receipts')->nullOnDelete();
            $table->string('item_label');
            $table->unsignedInteger('pcs');
            $table->decimal('amount', 14, 2);
            $table->string('reason', 40); // shortage | damage | mixed
            $table->string('status', 32)->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_orders', 'received_pieces')) {
                $table->unsignedInteger('received_pieces')->default(0)->after('total_pieces');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            if (Schema::hasColumn('purchase_orders', 'received_pieces')) {
                $table->dropColumn('received_pieces');
            }
        });
        Schema::dropIfExists('supplier_claims');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('liquid_stock_batches');
        Schema::dropIfExists('grn_receipts');
    }
};
