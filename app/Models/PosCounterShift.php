<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosCounterShift extends Model
{
    protected $fillable = [
        'counter_id', 'opened_by', 'closed_by', 'operator_name', 'opening_cash',
        'expected_cash', 'expected_upi', 'expected_card', 'cash_counted', 'upi_counted', 'card_counted',
        'cash_variance', 'upi_variance', 'card_variance', 'status', 'open_idempotency_key',
        'open_payload_hash', 'close_idempotency_key', 'close_payload_hash', 'variance_reason', 'opened_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'opening_cash' => 'decimal:2', 'expected_cash' => 'decimal:2', 'expected_upi' => 'decimal:2',
            'expected_card' => 'decimal:2', 'cash_counted' => 'decimal:2', 'upi_counted' => 'decimal:2',
            'card_counted' => 'decimal:2', 'cash_variance' => 'decimal:2', 'upi_variance' => 'decimal:2',
            'card_variance' => 'decimal:2', 'opened_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(Counter::class);
    }
}