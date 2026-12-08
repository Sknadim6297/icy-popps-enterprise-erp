<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FranchiseSale extends Model
{
    protected $fillable = ['franchise_id', 'reported_on', 'sold_pcs', 'unit_sell_price', 'turnover', 'revenue_model', 'rate_val', 'hybrid_base', 'company_share', 'partner_share', 'idempotency_key', 'payload_hash', 'notes', 'reported_by'];
    protected function casts(): array { return ['reported_on' => 'date', 'unit_sell_price' => 'decimal:2', 'turnover' => 'decimal:2', 'rate_val' => 'decimal:2', 'hybrid_base' => 'decimal:2', 'company_share' => 'decimal:2', 'partner_share' => 'decimal:2']; }
    public function franchise(): BelongsTo { return $this->belongsTo(Franchise::class); }
    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reported_by'); }
    public function layers(): HasMany { return $this->hasMany(FranchiseSaleLayer::class, 'franchise_sale_id'); }
}
