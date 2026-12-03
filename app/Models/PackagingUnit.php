<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackagingUnit extends Model
{
    protected $fillable = ['code', 'name', 'base_pieces', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
