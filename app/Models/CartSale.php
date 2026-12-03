<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartSale extends Model
{
    protected $fillable = [
        'sale_number', 'cart_id', 'cart_shift_id', 'cart_stock_layer_id', 'product_id',
        'flavor_name', 'size_name', 'qty_pcs', 'unit_price', 'sale_amount', 'payment_mode',
        'unit_cost', 'cogs_amount', 'created_by', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'sale_amount' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'cogs_amount' => 'decimal:2',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CartShift::class, 'cart_shift_id');
    }
}
