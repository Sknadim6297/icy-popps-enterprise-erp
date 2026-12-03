<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = [
        'code', 'name', 'contact_person', 'mobile', 'email', 'address',
        'gstin', 'pan', 'opening_balance', 'payment_terms',
        'bank_name', 'bank_account_no', 'bank_ifsc', 'on_time_percent', 'is_active',
    ];

    protected $hidden = [
        'bank_account_no',
        'bank_ifsc',
    ];

    protected function casts(): array
    {
        return [
            'opening_balance' => 'decimal:2',
            'on_time_percent' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function toArrayWithBank(): array
    {
        return array_merge($this->makeVisible(['bank_account_no', 'bank_ifsc'])->toArray(), []);
    }
}
