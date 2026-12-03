<?php

namespace App\Models;

use App\Enums\GrnStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GrnReceipt extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'grn_number', 'purchase_order_id', 'purchase_order_item_id', 'supplier_id', 'warehouse_id',
        'product_id', 'flavor_name', 'size_name', 'status',
        'ordered_pcs', 'previously_received_pcs', 'received_pcs', 'damaged_pcs', 'accepted_pcs',
        'stocked_pcs', 'shortage_pcs', 'excess_pcs', 'excess_approved_pcs',
        'batch_number', 'expiry_date', 'pieces_per_packet_snapshot', 'packets_per_box_snapshot',
        'unit_rate_snapshot', 'accepted_value', 'claim_value',
        'is_family_pack', 'destination_hint',
        'created_by', 'posted_by', 'posted_at', 'idempotency_key', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'status' => GrnStatus::class,
            'expiry_date' => 'date',
            'unit_rate_snapshot' => 'decimal:4',
            'accepted_value' => 'decimal:2',
            'claim_value' => 'decimal:2',
            'is_family_pack' => 'boolean',
            'posted_at' => 'datetime',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function liquidBatches(): HasMany
    {
        return $this->hasMany(LiquidStockBatch::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(SupplierClaim::class);
    }
}
