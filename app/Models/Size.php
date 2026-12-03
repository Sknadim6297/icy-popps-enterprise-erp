<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Size extends Model
{
    protected $fillable = ['code', 'name', 'volume_ml', 'label', 'mrp_default', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'volume_ml' => 'integer',
            'mrp_default' => 'decimal:2',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
