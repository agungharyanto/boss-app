<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use App\Support\Address\AddressParser;
use Illuminate\Support\Collection;

/**
 * v0.10.6 — CRUD master "Wilayah Layanan" + desa yang di-cover. Aturan utama:
 * SATU desa (ternormalisasi) hanya boleh milik SATU wilayah per tenant.
 */
class ServiceRegionService
{
    public function createRegion(int $tenantId, string $name): ServiceRegion
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Nama wilayah wajib diisi.');
        }
        if (ServiceRegion::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('name', $name)->exists()) {
            throw new \RuntimeException("Wilayah \"{$name}\" sudah ada.");
        }

        return ServiceRegion::withoutGlobalScopes()->create(['tenant_id' => $tenantId, 'name' => $name]);
    }

    public function renameRegion(ServiceRegion $region, string $name): void
    {
        $name = trim($name);
        if ($name === '') {
            throw new \InvalidArgumentException('Nama wilayah wajib diisi.');
        }
        if (ServiceRegion::withoutGlobalScopes()->where('tenant_id', $region->tenant_id)->where('name', $name)->where('id', '!=', $region->id)->exists()) {
            throw new \RuntimeException("Wilayah \"{$name}\" sudah ada.");
        }
        $region->update(['name' => $name]);
    }

    public function deleteRegion(ServiceRegion $region): void
    {
        // Desa & pivot teknisi ikut terhapus via cascade FK.
        $region->delete();
    }

    /**
     * Tambah banyak desa sekaligus (dipisah koma/baris). Mengembalikan ringkasan
     * {added, skipped_existing_here, rejected}. Desa yang sudah di wilayah LAIN
     * ditolak (sebut wilayahnya); yang sudah di wilayah ini dilewati.
     *
     * @return array{added: int, skipped: int, rejected: array<int, string>}
     */
    public function addVillages(ServiceRegion $region, string $raw, ?string $districtName = null): array
    {
        $tenantId = (int) $region->tenant_id;
        $names = collect(preg_split('/[,\n\r]+/', $raw))
            ->map(fn ($x) => trim((string) $x))
            ->filter()
            ->unique(fn ($x) => AddressParser::normalizeVillage($x))
            ->values();

        $added = 0;
        $skipped = 0;
        $rejected = [];

        foreach ($names as $name) {
            $norm = AddressParser::normalizeVillage($name);
            if ($norm === '') {
                continue;
            }
            $existing = ServiceRegionVillage::where('tenant_id', $tenantId)->where('village_name_normalized', $norm)->first();
            if ($existing !== null) {
                if ((int) $existing->service_region_id === (int) $region->id) {
                    $skipped++;
                } else {
                    $otherName = ServiceRegion::withoutGlobalScopes()->find($existing->service_region_id)?->name ?? '?';
                    $rejected[] = "{$name} (sudah di wilayah \"{$otherName}\")";
                }

                continue;
            }
            ServiceRegionVillage::create([
                'tenant_id' => $tenantId,
                'service_region_id' => $region->id,
                'village_name' => $name,
                'village_name_normalized' => $norm,
                'district_name' => $districtName !== null && trim($districtName) !== '' ? trim($districtName) : null,
            ]);
            $added++;
        }

        return ['added' => $added, 'skipped' => $skipped, 'rejected' => $rejected];
    }

    public function removeVillage(ServiceRegionVillage $village): void
    {
        $village->delete();
    }

    /** Jumlah pelanggan (install_village_normalized) per wilayah. */
    public function customerCountFor(ServiceRegion $region): int
    {
        $norms = $region->villages()->pluck('village_name_normalized')->all();
        if ($norms === []) {
            return 0;
        }

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $region->tenant_id)
            ->whereIn('install_village_normalized', $norms)
            ->count();
    }

    /**
     * Desa pemasangan (ternormalisasi) yang BELUM terpetakan ke wilayah mana pun,
     * dengan jumlah pelanggan — bahan admin menambah ke wilayah.
     *
     * @return Collection<int, object{village: string, sample: string, customers: int}>
     */
    public function unmappedVillages(int $tenantId): Collection
    {
        $mapped = ServiceRegionVillage::where('tenant_id', $tenantId)->pluck('village_name_normalized')->all();

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('install_village_normalized')
            ->where('install_village_normalized', '!=', '')
            ->when($mapped !== [], fn ($q) => $q->whereNotIn('install_village_normalized', $mapped))
            ->selectRaw('install_village_normalized as village, MIN(install_village) as sample, count(*) as customers')
            ->groupBy('install_village_normalized')
            ->orderByDesc('customers')
            ->get();
    }
}
