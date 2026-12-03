<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartStockLayer extends Model
{
    protected $fillable = [
        'cart_id', 'product_id', 'frozen_zone_stock_id', 'freezing_batch_id',
        'zone_code', 'flavor_name', 'size_name', 'qty_pcs', 'unit_cost', 'mrp',
        'selling_price', 'expiry_date', 'source_batch_code', 'freezing_batch_number',
        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
            'mrp' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'expiry_date' => 'date',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isExpired(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->lt(now()->startOfDay());
    }
}
