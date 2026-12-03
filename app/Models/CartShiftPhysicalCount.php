<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartShiftPhysicalCount extends Model
{
    protected $fillable = [
        'cart_shift_id', 'product_id', 'cart_stock_layer_id', 'flavor_name', 'size_name',
        'zone_code', 'batch_number', 'expiry_date', 'system_pcs', 'physical_pcs',
        'variance_pcs', 'unit_cost', 'variance_value', 'reason', 'approved',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'unit_cost' => 'decimal:4',
            'variance_value' => 'decimal:2',
            'approved' => 'boolean',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CartShift::class, 'cart_shift_id');
    }
}
