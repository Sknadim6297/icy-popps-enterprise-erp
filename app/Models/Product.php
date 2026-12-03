<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'product_code', 'sku', 'name', 'flavor_id', 'size_id', 'category_id',
        'selling_price', 'mrp', 'purchase_rate', 'cost_per_piece', 'barcode',
        'image_path', 'min_stock', 'max_stock', 'reorder_level',
        'batch_tracking', 'expiry_tracking', 'pieces_per_packet', 'packets_per_box',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'selling_price' => 'decimal:2',
            'mrp' => 'decimal:2',
            'purchase_rate' => 'decimal:4',
            'cost_per_piece' => 'decimal:4',
            'batch_tracking' => 'boolean',
            'expiry_tracking' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function flavor(): BelongsTo
    {
        return $this->belongsTo(Flavor::class);
    }

    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function supplierProducts(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function piecesPerBox(): int
    {
        return (int) $this->pieces_per_packet * (int) $this->packets_per_box;
    }
}
