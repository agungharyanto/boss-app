<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Support\Address\AddressParser;

/**
 * v0.10.6 (revisi) — simpan Alamat PEMASANGAN pakai KODE kelurahan resmi
 * (install_village_code → reg_villages). Teks KTP (`customers.address`) TIDAK
 * pernah diubah. `install_address_detail` = teks "Alamat lengkap" pemasangan
 * (jalan/RT/RW/patokan).
 *
 * backfillFromKtp() tetap mengisi kolom teks parse lama
 * (install_village/district/regency) — itu SUMBER DATA untuk alat
 * "Seragamkan Alamat" yang memetakannya ke kode resmi. backfill TIDAK pernah
 * menebak kode resmi sendiri.
 */
class CustomerInstallAddressService
{
    /**
     * @param  array<string, mixed>  $data  Field: install_same_as_ktp(bool),
     *                                      install_address_detail, install_village_code. (ktp_village_code diisi
     *                                      pemanggil langsung di customer.)
     */
    public function applyFromInput(Customer $customer, array $data): void
    {
        $same = (bool) ($data['install_same_as_ktp'] ?? true);

        if ($same) {
            $customer->forceFill([
                'install_same_as_ktp' => true,
                'install_address_detail' => null,
                'install_village_code' => $customer->ktp_village_code,
                'install_address_needs_review' => false,
                'install_address_updated_at' => now(),
            ])->save();

            return;
        }

        $customer->forceFill([
            'install_same_as_ktp' => false,
            'install_address_detail' => $this->clean($data['install_address_detail'] ?? null),
            'install_village_code' => $this->clean($data['install_village_code'] ?? null),
            'install_address_needs_review' => false,
            'install_address_updated_at' => now(),
        ])->save();
    }

    /**
     * v0.10.6 (revisi) — set install_village_code resmi untuk SATU pelanggan
     * (alat Seragamkan, per-pelanggan atau massal). Bila $markReviewed true,
     * sekaligus lepas flag needs_review. TIDAK menyentuh customers.address.
     */
    public function assignOfficialVillage(Customer $customer, string $villageCode, bool $markReviewed = false): void
    {
        $fill = [
            'install_village_code' => $villageCode,
            'install_address_updated_at' => now(),
        ];
        if ($customer->install_same_as_ktp) {
            // Pelanggan "sama dengan KTP": kode KTP ikut diisi (sumber kebenaran).
            $fill['ktp_village_code'] = $villageCode;
        }
        if ($markReviewed) {
            $fill['install_address_needs_review'] = false;
        }
        $customer->forceFill($fill)->save();
    }

    /**
     * Backfill TEKS parse lama dari alamat KTP (needs_review=true). Sumber data
     * alat Seragamkan. TIDAK menyentuh customers.address, TIDAK mengisi kode.
     * Mengembalikan true bila dapat desa (teks).
     */
    public function backfillFromKtp(Customer $customer): bool
    {
        $parsed = AddressParser::parse($customer->address);
        $village = $parsed['village'];

        $customer->forceFill([
            'install_same_as_ktp' => true,
            'install_village' => $village,
            'install_village_normalized' => $village !== null ? AddressParser::normalizeVillage($village) : null,
            'install_district' => $parsed['district'],
            'install_regency' => $parsed['regency'],
            'install_address_needs_review' => true,
            'install_address_updated_at' => now(),
        ])->save();

        return $village !== null;
    }

    private function clean(mixed $v): ?string
    {
        $v = trim((string) ($v ?? ''));

        return $v === '' ? null : $v;
    }
}
