<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingAccount extends Model
{
    protected $table = 'accounting_accounts';
    protected $fillable = ['code', 'name', 'classification', 'normal_balance', 'is_control', 'is_active'];
    protected function casts(): array { return ['is_control' => 'boolean', 'is_active' => 'boolean']; }
    public function lines(): HasMany { return $this->hasMany(AccountingJournalLine::class, 'account_id'); }
}
