<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleReturnItem extends Model
{
    protected $fillable = ['pos_sale_return_id', 'pos_sale_item_id', 'pos_sale_allocation_id', 'qty_pcs', 'refund_amount', 'quality_approved', 'restocked_pcs'];

    protected function casts(): array
    {
        return ['refund_amount' => 'decimal:2', 'quality_approved' => 'boolean'];
    }

    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(PosSaleReturn::class, 'pos_sale_return_id');
    }

    public function saleAllocation(): BelongsTo
    {
        return $this->belongsTo(PosSaleAllocation::class, 'pos_sale_allocation_id');
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(PosSaleItem::class, 'pos_sale_item_id');
    }
}