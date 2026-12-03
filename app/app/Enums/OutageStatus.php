<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — status insiden.
 */
enum OutageStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Terbuka',
            self::Resolved => 'Selesai',
        };
    }
}
