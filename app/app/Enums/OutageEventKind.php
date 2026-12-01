<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — jenis kejadian di timeline insiden
 * (outage_incident_events.kind). Disimpan sebagai string; enum ini untuk
 * keamanan tipe + label tampilan.
 */
enum OutageEventKind: string
{
    case Opened = 'opened';
    case CustomerDown = 'customer_down';
    case CustomerRecovered = 'customer_recovered';
    case Vlan9Check = 'vlan9_check';
    case Escalated = 'escalated';
    case Note = 'note';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Opened => 'Insiden dibuka',
            self::CustomerDown => 'Pelanggan down',
            self::CustomerRecovered => 'Pelanggan pulih',
            self::Vlan9Check => 'Cek VLAN 9',
            self::Escalated => 'Eskalasi',
            self::Note => 'Catatan',
            self::Resolved => 'Insiden selesai',
        };
    }
}
