<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseSettlement extends Model
{
    protected $fillable = ['franchise_id', 'amount', 'payment_method', 'payment_reference', 'settled_on', 'idempotency_key', 'notes', 'processed_by'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'settled_on' => 'date']; }
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
}
