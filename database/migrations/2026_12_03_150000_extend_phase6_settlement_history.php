<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive Module 6 acceptance: separate variances, damage pcs, physical count lines.
 * Does not mutate existing business transaction amounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_shifts', function (Blueprint $table) {
            $table->unsignedInteger('damage_pcs')->default(0)->after('melt_pcs');
            $table->decimal('upi_variance', 14, 2)->default(0)->after('cash_variance');
            $table->decimal('total_variance', 14, 2)->default(0)->after('upi_variance');
            $table->boolean('collection_entered')->default(false)->after('total_variance');
        });

        // Mark already-settled shifts as having completed collection entry (historical).
        if (Schema::hasTable('cart_shifts')) {
            DB::table('cart_shifts')->where('status', 'settled')->update(['collection_entered' => true]);
        }

        Schema::create('cart_shift_physical_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_shift_id')->constrained('cart_shifts')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('cart_stock_layer_id')->nullable()->constrained('cart_stock_layers')->nullOnDelete();
            $table->string('flavor_name');
            $table->string('size_name');
            $table->string('zone_code', 64)->nullable();
            $table->string('batch_number', 40)->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('system_pcs')->default(0);
            $table->unsignedInteger('physical_pcs')->default(0);
            $table->integer('variance_pcs')->default(0);
            $table->decimal('unit_cost', 14, 4)->default(0);
            $table->decimal('variance_value', 14, 2)->default(0);
            $table->string('reason')->nullable();
            $table->boolean('approved')->default(false);
            $table->timestamps();
            $table->index(['cart_shift_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_shift_physical_counts');
        Schema::table('cart_shifts', function (Blueprint $table) {
            $table->dropColumn(['damage_pcs', 'upi_variance', 'total_variance', 'collection_entered']);
        });
    }
};
