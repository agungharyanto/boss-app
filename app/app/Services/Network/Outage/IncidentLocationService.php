<?php

namespace App\Services\Network\Outage;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Customer;
use App\Models\FiberNode;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\RegVillage;
use App\Models\ServiceRegionVillage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.3 — satu sumber kebenaran LOKASI insiden, dipakai pesan grup, halaman
 * /outage, detail insiden, dan halaman peta gangguan.
 *
 * Wilayah diturunkan OTOMATIS dari topologi v0.16: ODP → induk (ODC/OTB/
 * closure, fiber_nodes) → kabel/core ber-OLT (fiber_cores.olt_device_id) =
 * nama OLT. Bila rantai tak sampai OLT → label ODC/OTB teratas. Bila insiden
 * tak punya ODP (linkage pelanggan↔ODP belum terisi) → alamat pelanggan
 * terbaik yang tersedia. Semua pembacaan read-only (tidak mengubah topologi).
 *
 * ODP sebuah insiden diresolusi berurutan:
 *   1. location_odp_ids eksplisit (insiden UJI / korelasi nyata ke depan),
 *   2. scope_key bila scope ODP (korelasi memakai id ODP sebagai key),
 *   3. pelanggan terdampak → subscriptions → odp_ports.subscription_id → ODP.
 */
class IncidentLocationService
{
    private const MAX_CLIMB = 8;

    /** Maks ODP yang ditampilkan sebagai link Maps di pesan grup. */
    public const MAX_MAP_LINKS = 3;

    /**
     * Label tampilan per scope (bagian kosong dibuang, tanpa "-").
     */
    public function label(OutageIncident $incident): string
    {
        $parts = match ($incident->scope_type) {
            OutageScopeType::Odp => $this->odpLabelParts($incident),
            OutageScopeType::Vlan => [$incident->scope_label, $this->regionPart($incident)],
            OutageScopeType::Nas => [$incident->scope_label],
            OutageScopeType::Customer => [$incident->scope_label, $this->regionPart($incident)],
            default => $this->areaLabelParts($incident), // AreaUnknown
        };

        $parts = array_values(array_filter(
            $parts,
            fn ($p) => $p !== null && trim((string) $p) !== ''
        ));

        return $parts === [] ? (string) $incident->scope_label : implode(' · ', $parts);
    }

    /**
     * Link Google Maps per ODP terdampak (maks 3), hanya ODP ber-GPS.
     * URL hanya memuat koordinat ODP — TIDAK ada data pribadi.
     *
     * @return list<array{code: string, url: string}>
     */
    public function mapLinks(OutageIncident $incident): array
    {
        return $this->odpsFor($incident)
            ->filter(fn (Odp $o) => $o->latitude !== null && $o->longitude !== null)
            ->take(self::MAX_MAP_LINKS)
            ->map(fn (Odp $o) => ['code' => $this->odpCode($o), 'url' => $this->mapsUrl($o)])
            ->values()
            ->all();
    }

    /**
     * Titik untuk halaman peta: ODP terdampak ber-GPS (dan nanti pelanggan
     * ber-GPS). Warna mengikuti status insiden.
     *
     * @return list<array{type: string, latitude: float, longitude: float, label: string, color: string, maps: string}>
     */
    public function mapPoints(OutageIncident $incident): array
    {
        $color = $incident->status === OutageStatus::Resolved ? '#16a34a' : '#dc2626';

        $points = [];
        foreach ($this->odpsFor($incident) as $odp) {
            if ($odp->latitude === null || $odp->longitude === null) {
                continue;
            }
            $points[] = [
                'type' => 'odp',
                'latitude' => (float) $odp->latitude,
                'longitude' => (float) $odp->longitude,
                'label' => $this->odpCode($odp),
                'color' => $color,
                'maps' => $this->mapsUrl($odp),
            ];
        }

        return $points;
    }

    // ---- ODP resolution --------------------------------------------------

    /**
     * @return Collection<int, Odp>
     */
    public function odpsFor(OutageIncident $incident): Collection
    {
        // 1) override eksplisit (insiden UJI / korelasi nyata ke depan).
        $explicit = $incident->location_odp_ids ?? [];
        if ($explicit !== []) {
            $order = array_values($explicit);
            $byId = Odp::withoutGlobalScopes()->with('parent')->whereIn('id', $order)->get()->keyBy('id');

            return collect($order)
                ->map(fn ($id) => $byId->get((int) $id))
                ->filter()
                ->values();
        }

        // 2) scope ODP → scope_key = id ODP.
        if ($incident->scope_type === OutageScopeType::Odp && ctype_digit((string) $incident->scope_key)) {
            $odp = Odp::withoutGlobalScopes()->with('parent')->find((int) $incident->scope_key);

            return $odp !== null ? collect([$odp]) : collect();
        }

        // 3) pelanggan terdampak → subscription → odp_ports → ODP (terbanyak dulu).
        $subIds = OutageIncidentCustomer::where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->pluck('subscription_id')
            ->filter()
            ->all();

        if ($subIds === []) {
            return collect();
        }

        $ordered = DB::table('odp_ports')
            ->whereIn('subscription_id', $subIds)
            ->whereNotNull('odp_id')
            ->selectRaw('odp_id, count(*) as c')
            ->groupBy('odp_id')
            ->orderByDesc('c')
            ->pluck('odp_id')
            ->all();

        if ($ordered === []) {
            return collect();
        }

        $byId = Odp::withoutGlobalScopes()->with('parent')->whereIn('id', $ordered)->get()->keyBy('id');

        return collect($ordered)->map(fn ($id) => $byId->get((int) $id))->filter()->values();
    }

    // ---- wilayah / jalur -------------------------------------------------

    /**
     * Wilayah = Nama Wilayah OLT (region_name) → nama OLT yang BUKAN hostname →
     * label ODC/OTB teratas bila rantai tak sampai OLT. Hostname OLT (mis.
     * c300.kaliwungu.bajastu.id) tidak pernah dipakai sebagai wilayah.
     */
    public function regionForOdp(Odp $odp): ?string
    {
        $olt = $this->oltDeviceClimb($odp);
        if ($olt !== null) {
            // OLT ditemukan tapi hanya punya hostname (region_name kosong &
            // name=hostname) → kembalikan null supaya bagian wilayah
            // dihilangkan / diisi cadangan (alamat), BUKAN jatuh ke label node.
            return $this->oltRegionDisplay($olt);
        }

        return $this->topNodeLabel($odp);
    }

    /** OLT dari rantai ODP terjangkau? (dipakai command pemilih ODP contoh). */
    public function oltNameForOdp(Odp $odp): ?string
    {
        return $this->oltDeviceClimb($odp)?->name;
    }

    /** Jalur = label induk langsung (ODC/OTB/closure). */
    public function pathForOdp(Odp $odp): ?string
    {
        $parent = $odp->parent;

        return $parent instanceof FiberNode && trim((string) $parent->local_label) !== ''
            ? $parent->local_label
            : null;
    }

    /** Wilayah dominan di antara pelanggan terdampak (OLT/ODC; fallback alamat). */
    public function dominantRegion(OutageIncident $incident): ?string
    {
        $regions = $this->odpsFor($incident)
            ->map(fn (Odp $o) => $this->regionForOdp($o))
            ->filter()
            ->all();

        if ($regions !== []) {
            $counts = array_count_values($regions);
            arsort($counts);

            return (string) array_key_first($counts);
        }

        return $this->dominantCustomerArea($incident);
    }

    /**
     * v0.10.4 — wilayah ramah pelanggan untuk notif gangguan. Prioritas:
     *  1. olt_devices.region_name APA ADANYA (tanpa potong),
     *  2. nama ODC (jalur) / kode ODP,
     *  3. desa/kelurahan dari alamat (diringkas, tanpa memotong di tengah kata),
     *  4. "lokasi Anda" bila tak ada yang layak.
     */
    public function customerNoticeRegion(OutageIncident $incident): string
    {
        $odps = $this->odpsFor($incident);

        $regionNames = $odps->map(fn (Odp $o) => $this->oltRegionNameRaw($o))->filter()->all();
        if ($regionNames !== []) {
            return $this->dominantValue($regionNames);
        }

        $names = $odps->map(fn (Odp $o) => trim((string) ($this->pathForOdp($o) ?? $this->odpCode($o))))
            ->filter(fn ($n) => $n !== '')
            ->all();
        if ($names !== []) {
            return $this->dominantValue($names);
        }

        $village = $this->dominantCustomerArea($incident);
        if ($village !== null && trim($village) !== '') {
            return $village;
        }

        return 'lokasi Anda';
    }

    private function oltRegionNameRaw(Odp $odp): ?string
    {
        $olt = $this->oltDeviceClimb($odp);
        $region = trim((string) ($olt?->region_name ?? ''));

        return $region !== '' ? $region : null;
    }

    /**
     * @param  list<string>  $values
     */
    private function dominantValue(array $values): string
    {
        $counts = array_count_values($values);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    // ---- internal --------------------------------------------------------

    /**
     * @return list<?string>
     */
    private function odpLabelParts(OutageIncident $incident): array
    {
        $odp = $this->odpsFor($incident)->first();
        if (! $odp instanceof Odp) {
            return [$incident->scope_label];
        }

        $path = $this->pathForOdp($odp);
        $region = $this->regionForOdp($odp);

        // Hindari redundansi: kalau wilayah = jalur (induk langsung juga titik
        // teratas), tampilkan jalur saja.
        if ($region !== null && $path !== null && $region === $path) {
            $region = null;
        }

        return [
            'ODP '.$this->odpCode($odp),
            $path !== null ? 'Jalur '.$path : null,
            $region !== null ? 'Wilayah '.$region : null,
        ];
    }

    /**
     * @return list<?string>
     */
    private function areaLabelParts(OutageIncident $incident): array
    {
        $dom = $this->dominantRegion($incident);

        return $dom !== null ? ['Wilayah '.$dom] : [$incident->scope_label];
    }

    private function regionPart(OutageIncident $incident): ?string
    {
        $dom = $this->dominantRegion($incident);

        return $dom !== null ? 'Wilayah '.$dom : null;
    }

    private function oltDeviceClimb(Odp $odp): ?OltDevice
    {
        $self = $this->oltDeviceAt($odp);
        if ($self !== null) {
            return $self;
        }

        $node = $odp->parent;
        $depth = 0;
        while ($node instanceof FiberNode && $depth < self::MAX_CLIMB) {
            $olt = $this->oltDeviceAt($node);
            if ($olt !== null) {
                return $olt;
            }
            $node = $node->parent;
            $depth++;
        }

        return null;
    }

    private function oltDeviceAt(Odp|FiberNode $node): ?OltDevice
    {
        $cables = $node->cablesAsFrom()->with('cores.oltDevice')->get()
            ->concat($node->cablesAsTo()->with('cores.oltDevice')->get());

        foreach ($cables as $cable) {
            foreach ($cable->cores as $core) {
                if ($core->olt_device_id !== null && $core->oltDevice !== null) {
                    return $core->oltDevice;
                }
            }
        }

        return null;
    }

    /**
     * Nama wilayah ramah untuk sebuah OLT: region_name bila diisi admin; bila
     * kosong, nama OLT HANYA bila bukan hostname. Hostname (mis.
     * c300.kaliwungu.bajastu.id) → null (tidak pernah ditampilkan di WA).
     */
    private function oltRegionDisplay(OltDevice $olt): ?string
    {
        $region = trim((string) ($olt->region_name ?? ''));
        if ($region !== '') {
            return $region;
        }

        $name = trim((string) ($olt->name ?? ''));
        if ($name !== '' && ! $this->looksLikeHostname($name)) {
            return $name;
        }

        return null;
    }

    /** Heuristik hostname: tanpa spasi + pola domain bertitik (a.b.c…). */
    private function looksLikeHostname(string $s): bool
    {
        if ($s === '' || str_contains($s, ' ')) {
            return false;
        }

        return (bool) preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $s);
    }

    private function topNodeLabel(Odp $odp): ?string
    {
        $node = $odp->parent;
        if (! $node instanceof FiberNode) {
            return null;
        }

        $label = null;
        $depth = 0;
        while ($node instanceof FiberNode && $depth < self::MAX_CLIMB) {
            if (trim((string) $node->local_label) !== '') {
                $label = $node->local_label;
            }
            $node = $node->parent;
            $depth++;
        }

        return $label;
    }

    private function dominantCustomerArea(OutageIncident $incident): ?string
    {
        $subIds = OutageIncidentCustomer::where('incident_id', $incident->id)
            ->whereNull('recovered_at')
            ->pluck('subscription_id')
            ->filter()
            ->all();

        if ($subIds === []) {
            return null;
        }

        $customerIds = DB::table('subscriptions')->whereIn('id', $subIds)->pluck('customer_id')->filter()->all();
        if ($customerIds === []) {
            return null;
        }

        $customers = Customer::withoutGlobalScopes()
            ->whereIn('id', $customerIds)
            ->get(['tenant_id', 'install_village_code', 'address']);

        // v0.10.6 (revisi) — utamakan nama grup Wilayah Layanan dari KODE
        // kelurahan pemasangan (service_region_villages.village_code), lalu nama
        // kelurahan resmi (reg_villages), baru jatuh ke heuristik parse alamat
        // KTP. Tanpa inject CustomerRegionResolver (hindari DI melingkar:
        // resolver meng-inject service ini).
        $tenantId = (int) ($customers->first()->tenant_id ?? 0);
        $codes = $customers->pluck('install_village_code')->filter()->unique()->values()->all();

        if ($codes !== [] && $tenantId > 0) {
            $regionByCode = ServiceRegionVillage::where('service_region_villages.tenant_id', $tenantId)
                ->whereIn('service_region_villages.village_code', $codes)
                ->join('service_regions', 'service_regions.id', '=', 'service_region_villages.service_region_id')
                ->pluck('service_regions.name', 'service_region_villages.village_code');
            $grouped = $customers
                ->map(fn ($c) => $regionByCode->get((string) $c->install_village_code))
                ->filter()
                ->all();
            if ($grouped !== []) {
                return $this->dominantValue($grouped);
            }

            // Belum dikelompokkan: pakai nama kelurahan resmi.
            $villageNames = RegVillage::whereIn('code', $codes)->pluck('name', 'code');
            $named = $customers
                ->map(fn ($c) => $villageNames->get((string) $c->install_village_code))
                ->filter()
                ->all();
            if ($named !== []) {
                return $this->dominantValue($named);
            }
        }

        $areas = $customers
            ->pluck('address')
            ->map(fn ($a) => $this->areaFromAddress((string) $a))
            ->filter()
            ->all();

        if ($areas === []) {
            return null;
        }

        $counts = array_count_values($areas);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Ambil "desa/kelurahan" terbaik dari alamat bebas (heuristik ringan).
     * v0.10.4: berhenti di kata kunci administratif (kec/kab/kota/rt/rw/koma/
     * provinsi) supaya tidak menyapu "Kec … Cilacap Jawa Tengah" dan TIDAK
     * memotong di tengah kata.
     */
    private function areaFromAddress(string $address): ?string
    {
        $address = trim((string) preg_replace('/\s+/', ' ', $address));
        if ($address === '') {
            return null;
        }

        if (preg_match('/\b(?:ds\.?|desa|kel\.?|kelurahan)\s+([A-Za-z][A-Za-z ]*?)(?=\s*(?:,|$|\b(?:kec|kecamatan|kab|kabupaten|kota|rt|rw|kode|prov|provinsi)\b))/i', $address, $m)) {
            $name = trim($m[1]);
            if ($name !== '') {
                return $name;
            }
        }

        // Cadangan: segmen pertama (sebelum koma), dibatasi di batas kata.
        $first = trim(explode(',', $address)[0]);

        return $first !== '' ? $this->limitWords($first, 30) : null;
    }

    /** Potong string pada batas kata terakhir ≤ $max (tidak di tengah kata). */
    private function limitWords(string $s, int $max): string
    {
        if (mb_strlen($s) <= $max) {
            return $s;
        }

        $cut = mb_substr($s, 0, $max);
        $sp = mb_strrpos($cut, ' ');

        return rtrim($sp !== false && $sp > 0 ? mb_substr($cut, 0, $sp) : $cut);
    }

    private function odpCode(Odp $odp): string
    {
        return $odp->code ?? $odp->name ?? ('ODP#'.$odp->id);
    }

    private function mapsUrl(Odp $odp): string
    {
        return 'https://maps.google.com/?q='.$odp->latitude.','.$odp->longitude;
    }
}
