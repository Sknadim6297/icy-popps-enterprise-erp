<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique('acct_code_uq');
            $table->string('name', 160);
            $table->string('classification', 16);
            $table->enum('normal_balance', ['DEBIT', 'CREDIT']);
            $table->boolean('is_control')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['classification', 'is_active'], 'acct_class_active_idx');
        });

        Schema::create('accounting_journal_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('entry_number', 40)->unique('aje_number_uq');
            $table->date('entry_date');
            $table->string('source_type', 160)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_key', 180)->unique('aje_source_key_uq');
            $table->string('narration', 500);
            $table->enum('status', ['POSTED', 'REVERSED'])->default('POSTED');
            $table->unsignedBigInteger('reversal_of_id')->nullable();
            $table->unsignedBigInteger('posted_by');
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->index(['entry_date', 'status'], 'aje_date_status_idx');
            $table->index(['source_type', 'source_id'], 'aje_source_idx');
            $table->foreign('reversal_of_id', 'aje_reversal_fk')->references('id')->on('accounting_journal_entries')->restrictOnDelete();
            $table->foreign('posted_by', 'aje_posted_by_fk')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('accounting_journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('account_id');
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'journal_entry_id'], 'ajl_account_entry_idx');
            $table->foreign('journal_entry_id', 'ajl_entry_fk')->references('id')->on('accounting_journal_entries')->restrictOnDelete();
            $table->foreign('account_id', 'ajl_account_fk')->references('id')->on('accounting_accounts')->restrictOnDelete();
        });

        $accounts = [
            ['1010', 'Cash-in-Hand', 'ASSET', 'DEBIT', true],
            ['1020', 'Bank', 'ASSET', 'DEBIT', true],
            ['1030', 'UPI Merchant Pool', 'ASSET', 'DEBIT', true],
            ['1040', 'Card Settlement Receivable', 'ASSET', 'DEBIT', true],
            ['1100', 'Accounts Receivable', 'ASSET', 'DEBIT', true],
            ['1200', 'Frozen Inventory', 'ASSET', 'DEBIT', true],
            ['2010', 'Accounts Payable', 'LIABILITY', 'CREDIT', true],
            ['3000', 'Owner Equity', 'EQUITY', 'CREDIT', true],
            ['4010', 'Sales Revenue', 'INCOME', 'CREDIT', false],
            ['4020', 'Franchise Company Share Income', 'INCOME', 'CREDIT', false],
            ['5010', 'Cost of Goods Sold', 'EXPENSE', 'DEBIT', false],
            ['5020', 'Inventory Losses and Adjustments', 'EXPENSE', 'DEBIT', false],
            ['5030', 'Sales Returns and Discounts', 'EXPENSE', 'DEBIT', false],
        ];
        foreach ($accounts as [$code, $name, $classification, $normal, $control]) {
            DB::table('accounting_accounts')->updateOrInsert(
                ['code' => $code],
                ['name' => $name, 'classification' => $classification, 'normal_balance' => $normal, 'is_control' => $control, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_journal_lines');
        Schema::dropIfExists('accounting_journal_entries');
        Schema::dropIfExists('accounting_accounts');
    }
};
