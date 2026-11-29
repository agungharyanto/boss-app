<?php

namespace App\Enums;

/**
 * v0.27.1 — jenis tagihan sekali bayar yang tersimpan sebagai TAGIHAN
 * TERTUNDA di subscription_charges (belum ditagih ke invoice sampai v0.27.2).
 */
enum SubscriptionChargeType: string
{
    case SetupFee = 'setup_fee';
    case DevicePurchase = 'device_purchase';

    public function label(): string
    {
        return match ($this) {
            self::SetupFee => 'Biaya Instalasi',
            self::DevicePurchase => 'Pembelian Perangkat',
        };
    }
}
