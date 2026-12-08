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
 * v0.10.6 — menentukan Wilayah Layanan seorang pelanggan (dipakai v0.10.7 untuk
 *
 * @mention teknisi wilayah). Urutan:
 *   1. desa PEMASANGAN (install_village_normalized) → service_region_villages
 *      → wilayah.
 *   2. fallback: ODP pelanggan → OLT region_name → cocokkan (case-insensitive)
 *      ke nama service_regions.
 *   3. else null (tidak diketahui).
 * Tanpa Auth-dependency: tenant_id eksplisit (dipanggil dari command/queue).
 */
class CustomerRegionResolver
{
    public function __construct(private readonly IncidentLocationService $location) {}

    public function resolve(Customer $customer): ?ServiceRegion
    {
        $tenantId = (int) $customer->tenant_id;

        // 1. desa pemasangan → wilayah.
        $norm = (string) $customer->install_village_normalized;
        if ($norm !== '') {
            $village = ServiceRegionVillage::where('tenant_id', $tenantId)
                ->where('village_name_normalized', $norm)
                ->first();
            if ($village !== null) {
                $region = ServiceRegion::withoutGlobalScopes()->find($village->service_region_id);
                if ($region !== null) {
                    return $region;
                }
            }
        }

        // 2. fallback ODP → OLT region_name → cocokkan nama wilayah.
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

    /**
     * Teknisi AKTIF yang memegang wilayah ini.
     *
     * @return Collection<int, Technician>
     */
    public function techniciansFor(ServiceRegion $region): Collection
    {
        return $region->technicians()
            ->withoutGlobalScopes()
            ->where('technicians.status', 'active')
            ->get();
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
