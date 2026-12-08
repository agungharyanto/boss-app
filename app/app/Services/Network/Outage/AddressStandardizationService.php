<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use Illuminate\Support\Collection;

/**
 * v0.10.6 (revisi) — alat "Seragamkan Alamat": petakan nilai desa hasil parse
 * lama (install_village_normalized, teks) ke KODE kelurahan resmi, massal per
 * nilai. Tidak pernah menyentuh customers.address (teks KTP).
 */
class AddressStandardizationService
{
    private const PROTECTED_IDS = [34, 571, 572, 573];

    /**
     * Nilai desa parse lama yang BELUM punya install_village_code, dengan
     * jumlah pelanggan + contoh nama + saran kelurahan resmi (prioritas Cilacap
     * 33.01 lalu Jateng 33).
     *
     * @return Collection<int, object{normalized: string, sample_text: string, sample_name: string, customers: int, suggestions: array<int, array{code: string, label: string}>}>
     */
    public function unmappedParseValues(int $tenantId): Collection
    {
        $rows = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('install_village_code')
            ->whereNotNull('install_village_normalized')
            ->where('install_village_normalized', '!=', '')
            ->selectRaw('install_village_normalized as normalized, count(*) as customers, min(install_village) as sample_text, min(name) as sample_name')
            ->groupBy('install_village_normalized')
            ->orderByDesc('customers')
            ->get();

        $lookup = app(RegionLookupService::class);

        return $rows->map(function ($r) use ($lookup) {
            $results = $lookup->searchVillages($r->normalized, 20);
            // Prioritaskan Cilacap (33.01), lalu Jateng (33).
            $sorted = $results->sortBy(fn ($x) => str_starts_with($x['code'], '33.01') ? 0 : (str_starts_with($x['code'], '33') ? 1 : 2))->values();

            return (object) [
                'normalized' => $r->normalized,
                'sample_text' => (string) $r->sample_text,
                'sample_name' => (string) $r->sample_name,
                'customers' => (int) $r->customers,
                'suggestions' => $sorted->take(5)->all(),
            ];
        });
    }

    /**
     * Terapkan kode kelurahan ke SEMUA pelanggan dengan nilai parse ini yang
     * belum ter-kode (kecuali pelanggan dilindungi). Mengembalikan jumlah
     * pelanggan terdampak.
     */
    public function applyMapping(int $tenantId, string $normalized, string $villageCode, bool $markReviewed = false): int
    {
        $service = app(CustomerInstallAddressService::class);

        $customers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('install_village_code')
            ->where('install_village_normalized', $normalized)
            ->whereNotIn('id', self::PROTECTED_IDS)
            ->get();

        foreach ($customers as $customer) {
            $service->assignOfficialVillage($customer, $villageCode, $markReviewed);
        }

        return $customers->count();
    }

    /** Jumlah pelanggan tanpa desa parse sama sekali (perlu isi manual). */
    public function withoutParseVillageCount(int $tenantId): int
    {
        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('install_village_code')
            ->where(fn ($q) => $q->whereNull('install_village_normalized')->orWhere('install_village_normalized', ''))
            ->whereNotIn('id', self::PROTECTED_IDS)
            ->count();
    }
}
