<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FrozenZoneStock extends Model
{
    protected $table = 'frozen_zone_stock';

    protected $fillable = [
        'zone_code', 'product_id', 'flavor_name', 'size_name',
        'existing_pcs', 'added_pcs', 'net_dispatch_pcs',
        'mrp', 'cost_per_piece',
        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
        'last_freezing_batch_id', 'last_grn_receipt_id',
    ];

    protected function casts(): array
    {
        return [
            'mrp' => 'decimal:2',
            'cost_per_piece' => 'decimal:4',
        ];
    }

    public function livePcs(): int
    {
        return max(0, (int) $this->existing_pcs + (int) $this->added_pcs - (int) $this->net_dispatch_pcs);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function lastFreezingBatch(): BelongsTo
    {
        return $this->belongsTo(FreezingBatch::class, 'last_freezing_batch_id');
    }
}
