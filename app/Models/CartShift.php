<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CartShift extends Model
{
    protected $fillable = [
        'shift_number', 'cart_id', 'shift_date', 'shift_type', 'operator_name', 'route_zone',
        'dispatch_time', 'opening_cash', 'cash_brought', 'bank_credited',
        'opening_stock_pcs', 'allocated_pcs', 'sold_pcs', 'returned_pcs', 'melt_pcs', 'damage_pcs', 'missing_pcs',
        'closing_stock_pcs', 'physical_closing_pcs',
        'sale_amount', 'cash_sale_amount', 'upi_sale_amount', 'cogs_amount', 'loss_value',
        'cash_variance', 'upi_variance', 'total_variance', 'collection_entered',
        'status', 'opened_by', 'settled_by', 'opened_at', 'settled_at',
        'idempotency_key', 'settle_idempotency_key', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'opening_cash' => 'decimal:2',
            'cash_brought' => 'decimal:2',
            'bank_credited' => 'decimal:2',
            'sale_amount' => 'decimal:2',
            'cash_sale_amount' => 'decimal:2',
            'upi_sale_amount' => 'decimal:2',
            'cogs_amount' => 'decimal:2',
            'loss_value' => 'decimal:2',
            'cash_variance' => 'decimal:2',
            'upi_variance' => 'decimal:2',
            'total_variance' => 'decimal:2',
            'collection_entered' => 'boolean',
            'opened_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(CartSale::class);
    }

    public function physicalCounts(): HasMany
    {
        return $this->hasMany(CartShiftPhysicalCount::class, 'cart_shift_id');
    }

    public function settlementCorrections(): HasMany
    {
        return $this->hasMany(CartShiftSettlementCorrection::class, 'cart_shift_id');
    }
}
