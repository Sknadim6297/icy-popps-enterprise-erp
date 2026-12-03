<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: Freezer fleet, freezing batches, frozen zone stock, temp logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('freezers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique(); // e.g. DEEP FREEZE 1, UN-FREEZE
            $table->string('dedicated_sku_zone');
            $table->string('location')->nullable();
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('capacity_boxes')->default(0);
            $table->unsignedInteger('capacity_pcs')->default(0); // boxes * 432
            $table->decimal('temp_c', 5, 1)->default(-20);
            $table->string('maintenance_note')->nullable();
            $table->boolean('is_ambient')->default(false); // UN-FREEZE ambient rack
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('freezer_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('freezer_id')->constrained()->cascadeOnDelete();
            $table->decimal('temp_c', 5, 1);
            $table->foreignId('logged_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('logged_at');
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('freezing_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_number', 40)->unique();
            $table->foreignId('freezer_id')->constrained()->restrictOnDelete();
            $table->foreignId('liquid_stock_batch_id')->nullable()->constrained('liquid_stock_batches')->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->string('source_batch_code', 80);
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('qty_pcs');
            $table->unsignedInteger('loss_pcs')->default(0);
            $table->unsignedInteger('ready_pcs')->default(0);
            $table->decimal('unit_cost', 14, 4);
            $table->unsignedInteger('pieces_per_packet_snapshot')->default(36);
            $table->unsignedInteger('packets_per_box_snapshot')->default(12);
            $table->string('start_time', 8)->nullable(); // HH:MM
            $table->string('end_time', 8)->nullable();
            $table->string('status', 32)->default('pending'); // pending | in_process | ready
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->index(['status', 'freezer_id']);
        });

        Schema::create('frozen_zone_stock', function (Blueprint $table) {
            $table->id();
            $table->string('zone_code', 64); // DEEP FREEZE 1 | DEEP FREEZE 2 | UN-FREEZE
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->unsignedInteger('existing_pcs')->default(0);
            $table->unsignedInteger('added_pcs')->default(0);
            $table->unsignedInteger('net_dispatch_pcs')->default(0);
            $table->decimal('mrp', 12, 2)->default(0);
            $table->decimal('cost_per_piece', 14, 4)->default(0);
            $table->unsignedInteger('pieces_per_packet_snapshot')->default(36);
            $table->unsignedInteger('packets_per_box_snapshot')->default(12);
            $table->foreignId('last_freezing_batch_id')->nullable()->constrained('freezing_batches')->nullOnDelete();
            $table->foreignId('last_grn_receipt_id')->nullable()->constrained('grn_receipts')->nullOnDelete();
            $table->timestamps();
            $table->unique(['zone_code', 'product_id']);
            $table->index('zone_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frozen_zone_stock');
        Schema::dropIfExists('freezing_batches');
        Schema::dropIfExists('freezer_logs');
        Schema::dropIfExists('freezers');
    }
};
