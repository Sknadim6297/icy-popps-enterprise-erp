<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent ledger for liquid warehouse transfer / adjust operations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liquid_stock_operations', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 64)->unique();
            $table->string('payload_hash', 64);
            $table->string('action_type', 16); // TRANSFER | ADJUST
            $table->foreignId('source_batch_id')->nullable()->constrained('liquid_stock_batches')->nullOnDelete();
            $table->foreignId('destination_batch_id')->nullable()->constrained('liquid_stock_batches')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->foreignId('warehouse_to_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->json('request_payload');
            $table->json('result_payload');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['action_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liquid_stock_operations');
    }
};
