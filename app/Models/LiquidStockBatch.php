<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LiquidStockBatch extends Model
{
    protected $fillable = [
        'batch_code', 'product_id', 'flavor_name', 'size_name', 'warehouse_id',
        'grn_receipt_id', 'purchase_order_id', 'expiry_date',
        'available_pcs', 'held_pcs', 'cost_per_piece',
        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
        'status', 'is_family_pack', 'destination_hint',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'cost_per_piece' => 'decimal:4',
            'is_family_pack' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function grnReceipt(): BelongsTo
    {
        return $this->belongsTo(GrnReceipt::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function displayPcs(): int
    {
        return (int) $this->available_pcs;
    }
}
