<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — hasil arp-ping VLAN 9 TR-069 dari router.
 */
enum Vlan9State: string
{
    case Up = 'up';
    case Down = 'down';
    case Unknown = 'unknown';
    case Unreachable = 'unreachable';

    public function label(): string
    {
        return match ($this) {
            self::Up => 'Terjawab (ARP)',
            self::Down => 'Tidak menjawab',
            self::Unknown => 'Belum diperiksa',
            self::Unreachable => 'Tak terjangkau (PPPoE hidup)',
        };
    }
}
