<?php

namespace App\Enums;

/**
 * v0.27.1 — status baris subscription_charges.
 *
 * - Pending: tagihan belum masuk invoice; boleh diedit.
 * - SettledExternally: sudah dibayar di lapangan; baris tetap disimpan untuk
 *   rincian, boleh diedit.
 * - Billed: sudah masuk sebuah invoice (v0.27.2) → HANYA-BACA (invoice_id
 *   terisi, billed_at terisi).
 * - Cancelled: dibatalkan (mis. nominal diubah jadi 0 atau ganti status
 *   perangkat); tetap disimpan sebagai jejak, boleh diaktifkan ulang.
 */
enum SubscriptionChargeStatus: string
{
    case Pending = 'pending';
    case Billed = 'billed';
    case SettledExternally = 'settled_externally';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Belum Ditagih',
            self::Billed => 'Sudah Masuk Invoice',
            self::SettledExternally => 'Sudah Dibayar di Lapangan',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * Baris yang boleh diedit/ubah nominal/status lewat SubscriptionFeeService.
     * Billed hanya-baca.
     */
    public function isEditable(): bool
    {
        return $this !== self::Billed;
    }
}
