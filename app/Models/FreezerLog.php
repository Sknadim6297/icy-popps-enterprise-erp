<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FreezerLog extends Model
{
    protected $fillable = [
        'freezer_id', 'temp_c', 'logged_by', 'logged_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'temp_c' => 'decimal:1',
            'logged_at' => 'datetime',
        ];
    }

    public function freezer(): BelongsTo
    {
        return $this->belongsTo(Freezer::class);
    }

    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
