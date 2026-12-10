<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            '5101' => ['rent', 'Rent'],
            '5102' => ['electricity', 'Electricity'],
            '5103' => ['maintenance', 'Freezer and equipment maintenance'],
            '5104' => ['cart-charging', 'Cart charging and battery expenses'],
            '5105' => ['transport', 'Transport and delivery'],
            '5106' => ['salary', 'Salary and incentives'],
            '5107' => ['marketing', 'Marketing and advertising'],
            '5108' => ['packaging', 'Packaging and consumables'],
            '5109' => ['office', 'Office expenses'],
            '5110' => ['franchise-support', 'Franchise support expenses'],
            '5111' => ['miscellaneous', 'Miscellaneous expenses'],
        ];
        if (DB::table('accounting_accounts')->whereIn('code', array_keys($categories))->exists()) {
            throw new RuntimeException('Module 10 expense account codes already exist; no accounts were overwritten.');
        }

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->foreignId('account_id')->unique()->constrained('accounting_accounts')->restrictOnDelete();
            $table->boolean('allows_manual_posting')->default(true);
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_number', 40)->unique();
            $table->foreignId('category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('asset_type', 12)->nullable();
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->string('asset_label', 255)->nullable();
            $table->date('expense_date')->index();
            $table->decimal('amount', 14, 2);
            $table->foreignId('payment_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('bill_reference', 120)->nullable();
            $table->string('narration', 450);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('request_key', 36)->unique();
            $table->char('payload_hash', 64);
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('accounting_journal_entries')->restrictOnDelete();
            $table->foreignId('reversal_journal_id')->nullable()->unique()->constrained('accounting_journal_entries')->restrictOnDelete();
            $table->timestamps();
            $table->index(['asset_type', 'asset_id']);
            $table->index(['branch_id', 'expense_date']);
        });

        DB::transaction(function () use ($categories) {
            foreach ($categories as $accountCode => [$code, $name]) {
                $account = DB::table('accounting_accounts')->insertGetId([
                    'code' => $accountCode, 'name' => $name, 'classification' => 'EXPENSE',
                    'normal_balance' => 'DEBIT', 'is_active' => true, 'is_control' => false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('expense_categories')->insert([
                    'code' => $code, 'name' => $name, 'account_id' => $account,
                    'allows_manual_posting' => $code !== 'salary',
                ]);
            }
            DB::table('departments')->insert(array_map(fn ($name) => ['name' => $name], [
                'Cold Chain & Operations', 'Field Cart Fleet', 'Logistics & Delivery', 'Sales & Marketing', 'Admin & Office',
            ]));
            foreach (['view', 'post', 'reverse'] as $ability) {
                DB::table('permissions')->insertOrIgnore([
                    'slug' => 'expense.'.$ability, 'name' => ucfirst($ability).' expenses',
                    'module' => 'expense-cost', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        $accountCodes = array_map('strval', range(5101, 5111));
        if (DB::table('expenses')->exists() || DB::table('accounting_journal_lines')
            ->whereIn('account_id', DB::table('accounting_accounts')->whereIn('code', $accountCodes)->select('id'))->exists()) {
            throw new RuntimeException('Cannot roll back Module 10 while posted expense records exist.');
        }
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('expense_categories');
        DB::table('accounting_accounts')->whereIn('code', $accountCodes)->delete();
    }
};
