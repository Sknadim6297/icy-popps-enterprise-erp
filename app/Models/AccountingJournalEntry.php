<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingJournalEntry extends Model
{
    protected $table = 'accounting_journal_entries';
    protected $fillable = ['entry_number', 'entry_date', 'source_type', 'source_id', 'source_key', 'narration', 'status', 'reversal_of_id', 'posted_by', 'posted_at'];
    protected function casts(): array { return ['entry_date' => 'date', 'posted_at' => 'datetime']; }
    public function lines(): HasMany { return $this->hasMany(AccountingJournalLine::class, 'journal_entry_id'); }
    public function poster(): BelongsTo { return $this->belongsTo(User::class, 'posted_by'); }
}
