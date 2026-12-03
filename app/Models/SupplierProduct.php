<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierProduct extends Model
{
    protected $fillable = [
        'supplier_id', 'product_id', 'supplier_sku',
        'rate_per_piece', 'rate_per_packet', 'rate_per_box',
        'pieces_per_packet', 'packets_per_box', 'min_order_qty',
        'order_unit', 'lead_time_days', 'effective_date', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rate_per_piece' => 'decimal:4',
            'rate_per_packet' => 'decimal:4',
            'rate_per_box' => 'decimal:4',
            'effective_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function priceHistories(): HasMany
    {
        return $this->hasMany(SupplierPriceHistory::class);
    }
}
