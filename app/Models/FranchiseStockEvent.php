<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseStockEvent extends Model
{
    protected $fillable = ['franchise_id', 'franchise_stock_layer_id', 'event_type', 'qty_pcs', 'unit_cost', 'total_cost', 'idempotency_key', 'reason', 'processed_by'];
    protected function casts(): array { return ['unit_cost' => 'decimal:4', 'total_cost' => 'decimal:2']; }
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    public function layer(): BelongsTo { return $this->belongsTo(FranchiseStockLayer::class, 'franchise_stock_layer_id'); }
}
