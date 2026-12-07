<?php

namespace App\Support\Whatsapp;

/**
 * v0.10.4 — konteks kirim UJI notifikasi gangguan ke pelanggan (analog
 * InvoiceSendContext). Dibangun HANYA oleh `App\Services\Network\Outage\
 * OutageCustomerNotifier` untuk insiden TEST (held) saat mode notif pelanggan
 * = uji/aktif — dijaga test arsitektur `OutageSendContextArchitectureTest`.
 *
 * Kehadiran objek ini pada jalur kirim notifikasi gangguan adalah SATU-SATUNYA
 * cara MELEWATI gerbang CustomerAutoSendGate untuk event
 * OutageCustomerNotice — dipakai HANYA untuk mengarahkan kiriman insiden TEST
 * ke NOMOR UJI tenant (Mode Uji), tidak pernah ke nomor pelanggan nyata.
 *
 * Fields:
 *  - recipientOverride: nomor tujuan pengganti = nomor uji tenant (Mode Uji).
 *    WAJIB terisi (TEST tidak pernah kirim ke nomor pelanggan asli).
 *  - isTest: tandai baris log sebagai uji (tidak dihitung "terkirim ke
 *    pelanggan").
 *  - captionPrefix: awalan pesan (mis. "[UJI → Nama Pelanggan]\n").
 */
final class OutageSendContext
{
    public function __construct(
        public readonly string $recipientOverride,
        public readonly bool $isTest = true,
        public readonly string $captionPrefix = '',
    ) {}
}
