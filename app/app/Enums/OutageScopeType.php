<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — cakupan insiden. Hierarki korelasi:
 * NAS > VLAN > ODP > pelanggan.
 */
enum OutageScopeType: string
{
    case Customer = 'customer';
    case AreaUnknown = 'area_unknown';
    case Vlan = 'vlan';
    case Odp = 'odp';
    case Nas = 'nas';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Pelanggan',
            self::AreaUnknown => 'Area (tak diketahui)',
            self::Vlan => 'VLAN',
            self::Odp => 'ODP',
            self::Nas => 'NAS',
        };
    }

    /**
     * Tingkat hierarki (lebih tinggi menyerap yang lebih rendah).
     */
    public function rank(): int
    {
        return match ($this) {
            self::Nas => 4,
            self::Vlan => 3,
            self::Odp => 2,
            self::AreaUnknown => 2,
            self::Customer => 1,
        };
    }
}
