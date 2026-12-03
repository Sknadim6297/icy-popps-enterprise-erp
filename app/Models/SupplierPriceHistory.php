<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPriceHistory extends Model
{
    protected $fillable = [
        'supplier_product_id', 'rate_per_piece', 'rate_per_packet', 'rate_per_box',
        'pieces_per_packet', 'packets_per_box', 'effective_from', 'effective_to', 'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'rate_per_piece' => 'decimal:4',
            'rate_per_packet' => 'decimal:4',
            'rate_per_box' => 'decimal:4',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function supplierProduct(): BelongsTo
    {
        return $this->belongsTo(SupplierProduct::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
