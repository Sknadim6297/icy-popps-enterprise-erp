<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseStockLayer extends Model
{
    protected $fillable = [
        'franchise_id', 'frozen_dispatch_id', 'product_id', 'freezing_batch_id', 'zone_code',
        'batch_number', 'source_batch_code', 'expiry_date', 'unit_cost', 'received_pcs', 'available_pcs',
    ];

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'unit_cost' => 'decimal:4'];
    }

    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    public function dispatch(): BelongsTo { return $this->belongsTo(FrozenDispatch::class, 'frozen_dispatch_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function batch(): BelongsTo { return $this->belongsTo(FreezingBatch::class, 'freezing_batch_id'); }
}
