<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LiquidStockOperation extends Model
{
    protected $fillable = [
        'idempotency_key',
        'payload_hash',
        'action_type',
        'source_batch_id',
        'destination_batch_id',
        'quantity',
        'warehouse_to_id',
        'request_payload',
        'result_payload',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'result_payload' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sourceBatch(): BelongsTo
    {
        return $this->belongsTo(LiquidStockBatch::class, 'source_batch_id');
    }

    public function destinationBatch(): BelongsTo
    {
        return $this->belongsTo(LiquidStockBatch::class, 'destination_batch_id');
    }
}
