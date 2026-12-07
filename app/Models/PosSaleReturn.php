<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleReturn extends Model
{
    protected $fillable = [
        'return_number', 'pos_sale_id', 'processed_by', 'reason', 'refund_method', 'refund_amount',
        'status', 'idempotency_key', 'payload_hash', 'processed_at',
    ];

    protected function casts(): array
    {
        return ['refund_amount' => 'decimal:2', 'processed_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosSaleReturnItem::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id');
    }
}