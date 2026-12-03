<?php

namespace App\Enums;

enum GrnStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Pending Post',
            self::Posted => 'Posted',
            self::Cancelled => 'Cancelled',
        };
    }
}
