<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Models\RegVillage;
use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use Illuminate\Support\Collection;

/**
 * v0.10.6 (revisi) — CRUD grup "Wilayah Layanan" sebagai PENGELOMPOKAN
 * kelurahan RESMI (kode reg_villages), bukan teks bebas. Dipakai untuk label
 * pesan WA + centang massal kelurahan di form teknisi. Satu kode kelurahan
 * hanya boleh milik satu grup per tenant.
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
        $region->delete(); // desa & pivot ikut cascade.
    }

    /**
     * Tambahkan kelurahan RESMI (kode) ke grup. Tolak bila kode sudah di grup
     * lain; skip bila sudah di grup ini.
     *
     * @return array{added: int, skipped: int, rejected: array<int, string>}
     */
    public function addVillageByCode(ServiceRegion $region, string $villageCode): array
    {
        $tenantId = (int) $region->tenant_id;
        $village = RegVillage::find($villageCode);
        if ($village === null) {
            return ['added' => 0, 'skipped' => 0, 'rejected' => ["Kode {$villageCode} tidak dikenal"]];
        }

        $existing = ServiceRegionVillage::where('tenant_id', $tenantId)->where('village_code', $villageCode)->first();
        if ($existing !== null) {
            if ((int) $existing->service_region_id === (int) $region->id) {
                return ['added' => 0, 'skipped' => 1, 'rejected' => []];
            }
            $otherName = ServiceRegion::withoutGlobalScopes()->find($existing->service_region_id)?->name ?? '?';

            return ['added' => 0, 'skipped' => 0, 'rejected' => ["{$village->name} (sudah di wilayah \"{$otherName}\")"]];
        }

        ServiceRegionVillage::create([
            'tenant_id' => $tenantId,
            'service_region_id' => $region->id,
            'village_code' => $villageCode,
            'village_name' => $village->name,
            'village_name_normalized' => $village->name_normalized,
            'district_name' => null,
        ]);

        return ['added' => 1, 'skipped' => 0, 'rejected' => []];
    }

    public function removeVillage(ServiceRegionVillage $village): void
    {
        $village->delete();
    }

    /** Jumlah pelanggan (install_village_code) di grup. */
    public function customerCountFor(ServiceRegion $region): int
    {
        $codes = $region->villages()->whereNotNull('village_code')->pluck('village_code')->all();
        if ($codes === []) {
            return 0;
        }

        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $region->tenant_id)
            ->whereIn('install_village_code', $codes)
            ->count();
    }

    /**
     * Kode kelurahan pemasangan yang BELUM masuk grup mana pun, dengan jumlah
     * pelanggan + label resmi — bahan admin menambah ke grup.
     *
     * @return Collection<int, object{code: string, label: ?string, customers: int}>
     */
    public function unmappedVillages(int $tenantId): Collection
    {
        $mapped = ServiceRegionVillage::where('tenant_id', $tenantId)->whereNotNull('village_code')->pluck('village_code')->all();

        $rows = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('install_village_code')
            ->when($mapped !== [], fn ($q) => $q->whereNotIn('install_village_code', $mapped))
            ->selectRaw('install_village_code as code, count(*) as customers')
            ->groupBy('install_village_code')
            ->orderByDesc('customers')
            ->get();

        $lookup = app(RegionLookupService::class);

        return $rows->map(fn ($r) => (object) [
            'code' => $r->code,
            'label' => $lookup->labelFor($r->code),
            'customers' => (int) $r->customers,
        ]);
    }
}
