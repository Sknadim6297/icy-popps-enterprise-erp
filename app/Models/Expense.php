<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = [
        'voucher_number', 'category_id', 'branch_id', 'department_id', 'asset_type', 'asset_id',
        'asset_label', 'expense_date', 'amount', 'payment_account_id', 'bill_reference',
        'narration', 'created_by', 'request_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'decimal:2'];
    }
}
