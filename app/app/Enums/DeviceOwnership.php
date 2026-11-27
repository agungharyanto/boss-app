<?php

namespace App\Enums;

/**
 * v0.27.1 — status kepemilikan perangkat PER LANGGANAN
 * (subscriptions.device_ownership).
 *
 * - Loaned (default): perangkat milik perusahaan, dipinjamkan selama
 *   berlangganan. Boleh ada sewa bulanan (subscriptions.device_monthly_rent,
 *   0 = gratis). Baru ditagih di v0.27.2.
 * - Purchased: perangkat dibeli pelanggan → sewa dipaksa 0; harga perangkat
 *   dicatat sebagai tagihan sekali bayar (subscription_charges type
 *   device_purchase).
 */
enum DeviceOwnership: string
{
    case Loaned = 'loaned';
    case Purchased = 'purchased';

    public function label(): string
    {
        return match ($this) {
            self::Loaned => 'Dipinjamkan',
            self::Purchased => 'Dibeli',
        };
    }
}
