<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id', 'product_id', 'flavor_id', 'size_id',
        'product_name', 'flavor_name', 'size_name', 'sku',
        'qty_boxes', 'qty_packets', 'qty_pieces', 'total_pieces',
        'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
        'order_unit', 'unit_rate', 'line_discount', 'line_total', 'received_pieces',
    ];

    protected function casts(): array
    {
        return [
            'unit_rate' => 'decimal:4',
            'line_discount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function flavor(): BelongsTo
    {
        return $this->belongsTo(Flavor::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
