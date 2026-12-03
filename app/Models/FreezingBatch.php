<?php

namespace App\Models;

use App\Enums\FreezingBatchStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FreezingBatch extends Model
{
    protected $fillable = [
        'batch_number', 'freezer_id', 'liquid_stock_batch_id', 'product_id',
        'flavor_name', 'size_name', 'source_batch_code', 'expiry_date',
        'qty_pcs', 'loss_pcs', 'ready_pcs', 'unit_cost',
        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
        'start_time', 'end_time', 'status',
        'created_by', 'started_by', 'started_at', 'completed_by', 'completed_at',
        'idempotency_key', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'unit_cost' => 'decimal:4',
            'status' => FreezingBatchStatus::class,
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function freezer(): BelongsTo
    {
        return $this->belongsTo(Freezer::class);
    }

    public function liquidBatch(): BelongsTo
    {
        return $this->belongsTo(LiquidStockBatch::class, 'liquid_stock_batch_id');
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
