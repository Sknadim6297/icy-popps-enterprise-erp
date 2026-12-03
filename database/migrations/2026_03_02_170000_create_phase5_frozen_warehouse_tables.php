<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5: Frozen warehouse — franchise outlets (allocation targets), dispatch ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('franchises', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique(); // FRN-01
            $table->string('name');
            $table->string('partner')->nullable();
            $table->string('kyc')->nullable();
            $table->date('valid_till')->nullable();
            $table->string('revenue_model', 32)->default('PCT_TURNOVER');
            $table->decimal('rate_val', 12, 2)->default(0);
            $table->decimal('hybrid_base', 12, 2)->default(0);
            $table->unsignedInteger('stock_pcs')->default(0);
            $table->decimal('turnover', 14, 2)->default(0);
            $table->decimal('receivable', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('frozen_dispatches', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_number', 40)->unique();
            $table->string('action_type', 24); // FRANCHISE | MELT | RECONCILE
            $table->foreignId('frozen_zone_stock_id')->constrained('frozen_zone_stock')->restrictOnDelete();
            $table->string('zone_code', 64);
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->integer('qty_pcs'); // positive issued / written off; reconcile may use signed via notes
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->decimal('mrp', 12, 2)->default(0);
            $table->foreignId('franchise_id')->nullable()->constrained('franchises')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['action_type', 'zone_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('frozen_dispatches');
        Schema::dropIfExists('franchises');
    }
};
