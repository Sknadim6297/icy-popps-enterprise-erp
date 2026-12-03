<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive: authorized financial-only settlement corrections.
 * Does not alter sales, returns, losses, or inventory.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_shift_settlement_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cart_shift_id')->constrained('cart_shifts')->restrictOnDelete();
            $table->string('correction_number', 40)->unique();
            $table->decimal('original_cash_brought', 14, 2);
            $table->decimal('original_bank_credited', 14, 2);
            $table->decimal('original_cash_variance', 14, 2);
            $table->decimal('original_upi_variance', 14, 2);
            $table->decimal('original_total_variance', 14, 2);
            $table->decimal('corrected_cash_brought', 14, 2);
            $table->decimal('corrected_bank_credited', 14, 2);
            $table->decimal('corrected_cash_variance', 14, 2);
            $table->decimal('corrected_upi_variance', 14, 2);
            $table->decimal('corrected_total_variance', 14, 2);
            $table->string('reason');
            $table->foreignId('corrected_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('corrected_at');
            $table->string('idempotency_key', 64)->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['cart_shift_id', 'corrected_at'], 'cart_settle_corr_shift_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_shift_settlement_corrections');
    }
};
