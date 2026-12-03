<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Freezer extends Model
{
    protected $fillable = [
        'code', 'dedicated_sku_zone', 'location', 'warehouse_id',
        'capacity_boxes', 'capacity_pcs', 'temp_c', 'maintenance_note',
        'is_ambient', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'temp_c' => 'decimal:1',
            'is_ambient' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(FreezerLog::class);
    }

    public function freezingBatches(): HasMany
    {
        return $this->hasMany(FreezingBatch::class);
    }
}
