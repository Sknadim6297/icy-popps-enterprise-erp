<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrozenDispatch extends Model
{
    protected $fillable = [
        'dispatch_number', 'action_type', 'frozen_zone_stock_id',
        'zone_code', 'product_id', 'flavor_name', 'size_name',
        'qty_pcs', 'unit_cost', 'mrp', 'franchise_id', 'cart_id', 'freezing_batch_id', 'batch_number', 'source_batch_code', 'expiry_date',
        'created_by', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'unit_cost' => 'decimal:4',
            'mrp' => 'decimal:2',
            'expiry_date' => 'date',
        ];
    }

    public function zoneStock(): BelongsTo
    {
        return $this->belongsTo(FrozenZoneStock::class, 'frozen_zone_stock_id');
    }

    public function franchise(): BelongsTo
    {
        return $this->belongsTo(Franchise::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
