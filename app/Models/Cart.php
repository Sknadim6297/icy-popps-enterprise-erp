<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cart extends Model
{
    protected $fillable = [
        'vid', 'name', 'cart_type', 'warehouse_id', 'route_zone', 'operating_location',
        'capacity_pcs', 'operator_name', 'contact_phone', 'registered_on',
        'status', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'registered_on' => 'date',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function layers(): HasMany
    {
        return $this->hasMany(CartStockLayer::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CartShift::class);
    }

    public function openShift(): HasOne
    {
        return $this->hasOne(CartShift::class)->where('status', 'open')->latestOfMany();
    }

    public function livePcs(): int
    {
        return (int) $this->layers()->sum('qty_pcs');
    }
}
