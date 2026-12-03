<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartStockOperation extends Model
{
    protected $fillable = [
        'operation_number', 'operation_type', 'cart_id', 'cart_shift_id', 'destination_cart_id',
        'frozen_zone_stock_id', 'cart_stock_layer_id', 'product_id', 'zone_code',
        'flavor_name', 'size_name', 'qty_pcs', 'unit_cost', 'total_cost',
        'created_by', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }
}
