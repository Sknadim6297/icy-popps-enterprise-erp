<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSale extends Model
{
    protected $fillable = [
        'invoice_number', 'counter_id', 'shift_id', 'sold_by', 'operator_name', 'sold_at',
        'subtotal', 'discount_percent', 'discount_amount', 'total_amount', 'cash_received', 'change_given',
        'payment_method', 'payment_reference', 'cogs_amount', 'gross_profit', 'discount_approval_status',
        'discount_approved_by', 'discount_approved_at', 'status', 'idempotency_key', 'payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'sold_at' => 'datetime', 'discount_approved_at' => 'datetime', 'subtotal' => 'decimal:2',
            'discount_percent' => 'decimal:2', 'discount_amount' => 'decimal:2', 'total_amount' => 'decimal:2',
            'cash_received' => 'decimal:2', 'change_given' => 'decimal:2', 'cogs_amount' => 'decimal:2',
            'gross_profit' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosSaleItem::class);
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(PosSaleReturn::class);
    }
}