<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingJournalLine extends Model
{
    protected $table = 'accounting_journal_lines';
    protected $fillable = ['journal_entry_id', 'account_id', 'debit', 'credit', 'description'];
    protected function casts(): array { return ['debit' => 'decimal:2', 'credit' => 'decimal:2']; }
    public function entry(): BelongsTo { return $this->belongsTo(AccountingJournalEntry::class, 'journal_entry_id'); }
    public function account(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'account_id'); }
}
