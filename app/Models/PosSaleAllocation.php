<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PosSaleAllocation extends Model
{
    protected $fillable = [
        'pos_sale_item_id', 'freezing_batch_id', 'batch_number', 'source_batch_code', 'expiry_date',
        'qty_pcs', 'unit_cost', 'total_cost',
    ];

    protected function casts(): array
    {
        return ['expiry_date' => 'date', 'unit_cost' => 'decimal:4', 'total_cost' => 'decimal:2'];
    }
}