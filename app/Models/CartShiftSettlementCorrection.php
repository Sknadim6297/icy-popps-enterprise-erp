<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartShiftSettlementCorrection extends Model
{
    protected $fillable = [
        'cart_shift_id', 'correction_number',
        'original_cash_brought', 'original_bank_credited',
        'original_cash_variance', 'original_upi_variance', 'original_total_variance',
        'corrected_cash_brought', 'corrected_bank_credited',
        'corrected_cash_variance', 'corrected_upi_variance', 'corrected_total_variance',
        'reason', 'corrected_by', 'corrected_at', 'idempotency_key', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'original_cash_brought' => 'decimal:2',
            'original_bank_credited' => 'decimal:2',
            'original_cash_variance' => 'decimal:2',
            'original_upi_variance' => 'decimal:2',
            'original_total_variance' => 'decimal:2',
            'corrected_cash_brought' => 'decimal:2',
            'corrected_bank_credited' => 'decimal:2',
            'corrected_cash_variance' => 'decimal:2',
            'corrected_upi_variance' => 'decimal:2',
            'corrected_total_variance' => 'decimal:2',
            'corrected_at' => 'datetime',
        ];
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CartShift::class, 'cart_shift_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by');
    }
}
