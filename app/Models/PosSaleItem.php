<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleItem extends Model
{
    protected $fillable = [
        'pos_sale_id', 'product_id', 'frozen_zone_stock_id', 'product_code', 'product_name', 'flavor_name',
        'size_name', 'unit_code', 'pieces_per_unit', 'quantity_units', 'quantity_pcs', 'unit_price',
        'gross_amount', 'discount_amount', 'net_amount', 'cogs_amount', 'gross_profit',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2', 'gross_amount' => 'decimal:2', 'discount_amount' => 'decimal:2',
            'net_amount' => 'decimal:2', 'cogs_amount' => 'decimal:2', 'gross_profit' => 'decimal:2',
        ];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PosSaleAllocation::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id');
    }
}