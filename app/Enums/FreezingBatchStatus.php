<?php

namespace App\Enums;

enum FreezingBatchStatus: string
{
    case Pending = 'pending';
    case InProcess = 'in_process';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InProcess => 'In Process',
            self::Ready => 'Ready',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'badge-amber',
            self::InProcess => 'badge-sky',
            self::Ready => 'badge-emerald',
        };
    }
}
