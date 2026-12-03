<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Franchise extends Model
{
    protected $fillable = [
        'code', 'name', 'partner', 'kyc', 'valid_till',
        'revenue_model', 'rate_val', 'hybrid_base',
        'stock_pcs', 'turnover', 'receivable', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'valid_till' => 'date',
            'rate_val' => 'decimal:2',
            'hybrid_base' => 'decimal:2',
            'turnover' => 'decimal:2',
            'receivable' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(FrozenDispatch::class);
    }
}
