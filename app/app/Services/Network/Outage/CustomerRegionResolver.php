<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\ServiceRegion;
use App\Models\ServiceRegionVillage;
use App\Models\Technician;
use Illuminate\Support\Collection;

/**
 * v0.10.6 (revisi) — tentukan Wilayah Layanan + teknisi seorang pelanggan
 * berdasarkan KODE kelurahan pemasangan (install_village_code), dipakai
 * v0.10.7 untuk @mention teknisi.
 *
 *  - techniciansForCustomer(): teknisi AKTIF yang area kerjanya
 *    (technician_villages) memuat kode kelurahan pemasangan pelanggan.
 *  - regionFor(): Wilayah Layanan (grup) untuk LABEL pesan — via
 *    service_region_villages.village_code; fallback ODP→OLT region_name.
 *
 * Tanpa Auth-dependency: tenant_id eksplisit (dipanggil dari command/queue).
 */
class CustomerRegionResolver
{
    public function __construct(private readonly IncidentLocationService $location) {}

    /** @return Collection<int, Technician> */
    public function techniciansForCustomer(Customer $customer): Collection
    {
        $code = (string) $customer->install_village_code;
        if ($code === '') {
            return collect();
        }

        return $this->techniciansForVillage((int) $customer->tenant_id, $code);
    }

    /** @return Collection<int, Technician> */
    public function techniciansForVillage(int $tenantId, string $villageCode): Collection
    {
        return Technician::withoutGlobalScopes()
            ->where('technicians.tenant_id', $tenantId)
            ->where('technicians.status', 'active')
            ->whereHas('villages', fn ($q) => $q->where('technician_villages.village_code', $villageCode))
            ->get();
    }

    public function regionFor(Customer $customer): ?ServiceRegion
    {
        $tenantId = (int) $customer->tenant_id;

        // 1. kode kelurahan pemasangan → grup Wilayah Layanan.
        $code = (string) $customer->install_village_code;
        if ($code !== '') {
            $mapped = ServiceRegionVillage::where('tenant_id', $tenantId)
                ->where('village_code', $code)
                ->first();
            if ($mapped !== null) {
                $region = ServiceRegion::withoutGlobalScopes()->find($mapped->service_region_id);
                if ($region !== null) {
                    return $region;
                }
            }
        }

        // 2. fallback ODP → OLT region_name → cocokkan nama grup.
        $odp = $this->customerOdp($customer);
        if ($odp !== null) {
            $regionName = $this->location->regionForOdp($odp);
            if ($regionName !== null && trim($regionName) !== '') {
                $region = ServiceRegion::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($regionName))])
                    ->first();
                if ($region !== null) {
                    return $region;
                }
            }
        }

        return null;
    }

    private function customerOdp(Customer $customer): ?Odp
    {
        $subIds = $customer->subscriptions()->withoutGlobalScopes()->pluck('id')->all();
        if ($subIds === []) {
            return null;
        }
        $odpId = OdpPort::query()
            ->whereIn('subscription_id', $subIds)
            ->whereNotNull('odp_id')
            ->value('odp_id');

        return $odpId !== null ? Odp::withoutGlobalScopes()->with('parent')->find($odpId) : null;
    }
}
