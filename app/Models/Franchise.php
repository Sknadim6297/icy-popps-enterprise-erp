<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Franchise extends Model
{
    protected $fillable = [
        'code', 'name', 'partner', 'kyc', 'valid_till',
        'contact_email', 'contact_phone', 'address', 'agreement_number', 'agreement_start', 'payment_terms',
        'revenue_model', 'rate_val', 'hybrid_base',
        'stock_pcs', 'turnover', 'receivable', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'valid_till' => 'date',
            'agreement_start' => 'date',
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

    public function stockLayers(): HasMany { return $this->hasMany(FranchiseStockLayer::class); }
    public function sales(): HasMany { return $this->hasMany(FranchiseSale::class); }
    public function stockEvents(): HasMany { return $this->hasMany(FranchiseStockEvent::class); }
    public function settlements(): HasMany { return $this->hasMany(FranchiseSettlement::class); }
}
