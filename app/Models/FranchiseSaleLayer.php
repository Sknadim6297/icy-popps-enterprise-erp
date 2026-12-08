<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseSaleLayer extends Model
{
    protected $fillable = ['franchise_sale_id', 'franchise_stock_layer_id', 'batch_number', 'expiry_date', 'unit_cost', 'qty_pcs', 'total_cost'];
    protected function casts(): array { return ['expiry_date' => 'date', 'unit_cost' => 'decimal:4', 'total_cost' => 'decimal:2']; }
    public function sale(): BelongsTo { return $this->belongsTo(FranchiseSale::class, 'franchise_sale_id'); }
    public function layer(): BelongsTo { return $this->belongsTo(FranchiseStockLayer::class, 'franchise_stock_layer_id'); }
}
