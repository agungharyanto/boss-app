<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Support\Address\AddressParser;

/**
 * v0.10.6 — menyimpan Alamat PEMASANGAN pelanggan (TIDAK pernah mengubah
 * `customers.address` = alamat KTP). same_as_ktp → desa/kecamatan/kabupaten
 * dari parse alamat KTP (bisa ditimpa manual). Input manual → needs_review=false.
 */
class CustomerInstallAddressService
{
    /**
     * Terapkan dari input form/API. Field (semua opsional kecuali desa bila
     * tidak sama & dipaksa pemanggil): same_as_ktp(bool), address_detail,
     * village, district, regency.
     *
     * @param  array<string, mixed>  $data
     */
    public function applyFromInput(Customer $customer, array $data): void
    {
        $same = (bool) ($data['install_same_as_ktp'] ?? true);

        if ($same) {
            // Desa/kecamatan/kabupaten boleh di-override manual; bila kosong,
            // ambil dari parse alamat KTP.
            $parsed = AddressParser::parse($customer->address);
            $village = $this->firstFilled($data['install_village'] ?? null, $parsed['village']);
            $district = $this->firstFilled($data['install_district'] ?? null, $parsed['district']);
            $regency = $this->firstFilled($data['install_regency'] ?? null, $parsed['regency']);

            $customer->forceFill([
                'install_same_as_ktp' => true,
                'install_address_detail' => null,
                'install_village' => $village,
                'install_village_normalized' => $village !== null ? AddressParser::normalizeVillage($village) : null,
                'install_district' => $district,
                'install_regency' => $regency,
                'install_address_needs_review' => false,
                'install_address_updated_at' => now(),
            ])->save();

            return;
        }

        $village = $this->clean($data['install_village'] ?? null);

        $customer->forceFill([
            'install_same_as_ktp' => false,
            'install_address_detail' => $this->clean($data['install_address_detail'] ?? null),
            'install_village' => $village,
            'install_village_normalized' => $village !== null ? AddressParser::normalizeVillage($village) : null,
            'install_district' => $this->clean($data['install_district'] ?? null),
            'install_regency' => $this->clean($data['install_regency'] ?? null),
            'install_address_needs_review' => false,
            'install_address_updated_at' => now(),
        ])->save();
    }

    /**
     * Backfill dari parse alamat KTP (same_as_ktp=true, needs_review=true).
     * TIDAK menyentuh customers.address. Mengembalikan true bila dapat desa.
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

    private function firstFilled(mixed ...$vals): ?string
    {
        foreach ($vals as $v) {
            $c = $this->clean($v);
            if ($c !== null) {
                return $c;
            }
        }

        return null;
    }
}
