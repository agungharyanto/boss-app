<?php

namespace App\Services\Network\Outage;

use App\Models\Customer;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\Technician;
use App\Support\WhatsappPhone;

/**
 * v0.10.7 (K2) — teknisi tertugas sebuah tiket/insiden: teknisi AKTIF yang
 * mencentang KODE kelurahan pemasangan pelanggan terdampak (insiden massal =
 * gabungan dari semua kelurahan pelanggan terdampak). Bila kode kosong / tak
 * ada teknisi yang cocok → SEMUA teknisi aktif.
 */
class TicketAssigneeResolver
{
    public function __construct(private readonly CustomerRegionResolver $regions) {}

    /**
     * @return list<array{technician_id: int, user_id: ?int, phone: ?string, name: string}>
     */
    public function resolve(OutageIncident $incident): array
    {
        $tenantId = (int) $incident->tenant_id;

        $customerIds = OutageIncidentCustomer::where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->pluck('customer_id')
            ->filter()
            ->unique()
            ->all();

        $codes = $customerIds === []
            ? []
            : Customer::withoutGlobalScopes()
                ->whereIn('id', $customerIds)
                ->whereNotNull('install_village_code')
                ->pluck('install_village_code')
                ->unique()
                ->values()
                ->all();

        $technicians = collect();
        foreach ($codes as $code) {
            $technicians = $technicians->merge($this->regions->techniciansForVillage($tenantId, $code));
        }
        $technicians = $technicians->unique('id');

        // Fallback K2: tak ada kode / tak ada teknisi cocok → semua teknisi aktif.
        if ($technicians->isEmpty()) {
            $technicians = Technician::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->get();
        }

        return $technicians->map(fn (Technician $t) => [
            'technician_id' => $t->id,
            'user_id' => $t->user_id,
            'phone' => $t->phone ? WhatsappPhone::normalize($t->phone) : null,
            'name' => $t->name,
        ])->values()->all();
    }

    /**
     * Nomor 62xxx dari daftar assignees (untuk @mention). Null phone dilewati.
     *
     * @param  list<array{technician_id: int, user_id: ?int, phone: ?string, name: string}>  $assignees
     * @return list<string>
     */
    public static function phones(array $assignees): array
    {
        return array_values(array_filter(array_map(fn ($a) => $a['phone'] ?? null, $assignees)));
    }
}
