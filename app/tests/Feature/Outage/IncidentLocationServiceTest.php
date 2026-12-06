<?php

namespace Tests\Feature\Outage;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Customer;
use App\Models\FiberCable;
use App\Models\FiberCore;
use App\Models\FiberNode;
use App\Models\Nas;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\IncidentLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncidentLocationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private IncidentLocationService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->svc = new IncidentLocationService;
    }

    private function odpUnderOlt(string $odpCode, string $odcLabel, ?string $oltName, ?string $regionName = null): Odp
    {
        $odc = FiberNode::factory()->create([
            'tenant_id' => $this->tenant->id,
            'node_type' => 'odc',
            'local_label' => $odcLabel,
            'parent_type' => null,
            'parent_id' => null,
        ]);

        if ($oltName !== null) {
            $nas = Nas::factory()->create(['tenant_id' => $this->tenant->id]);
            $olt = OltDevice::factory()->create([
                'tenant_id' => $this->tenant->id,
                'nas_id' => $nas->id,
                'name' => $oltName,
                'region_name' => $regionName,
            ]);
            $cable = FiberCable::factory()->create([
                'tenant_id' => $this->tenant->id,
                'from_type' => FiberNode::class,
                'from_id' => $odc->id,
                'to_type' => FiberNode::class,
                'to_id' => FiberNode::factory()->create(['tenant_id' => $this->tenant->id])->id,
            ]);
            FiberCore::factory()->create([
                'fiber_cable_id' => $cable->id,
                'olt_device_id' => $olt->id,
            ]);
        }

        return Odp::factory()->create([
            'tenant_id' => $this->tenant->id,
            'code' => $odpCode,
            'latitude' => -6.9,
            'longitude' => 109.65,
            'parent_type' => FiberNode::class,
            'parent_id' => $odc->id,
        ]);
    }

    private function incident(array $attrs = []): OutageIncident
    {
        return OutageIncident::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'code' => 'G0001',
            'scope_type' => OutageScopeType::AreaUnknown->value,
            'scope_key' => 'test-area',
            'scope_label' => 'Gangguan area',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'affected_count' => 3,
            'opened_at' => now(),
        ], $attrs));
    }

    public function test_label_odp_lengkap_dengan_jalur_dan_wilayah_olt(): void
    {
        $odp = $this->odpUnderOlt('ODP-A1', 'ODC-PWG', 'OLT-CILEG');
        $incident = $this->incident([
            'scope_type' => OutageScopeType::Odp->value,
            'scope_key' => (string) $odp->id,
            'scope_label' => 'ODP ODP-A1',
        ]);

        $this->assertSame('ODP ODP-A1 · Jalur ODC-PWG · Wilayah OLT-CILEG', $this->svc->label($incident));
    }

    public function test_label_odp_wilayah_dihilangkan_bila_sama_dengan_jalur(): void
    {
        // Tanpa OLT: wilayah = label ODC teratas = induk langsung → disuppress.
        $odp = $this->odpUnderOlt('ODP-B2', 'ODC-KELEP', null);
        $incident = $this->incident([
            'scope_type' => OutageScopeType::Odp->value,
            'scope_key' => (string) $odp->id,
            'scope_label' => 'ODP ODP-B2',
        ]);

        $this->assertSame('ODP ODP-B2 · Jalur ODC-KELEP', $this->svc->label($incident));
    }

    public function test_wilayah_dominan_dari_beberapa_odp(): void
    {
        $a = $this->odpUnderOlt('ODP-C1', 'ODC-1', 'OLT-UTAMA');
        $b = $this->odpUnderOlt('ODP-C2', 'ODC-2', 'OLT-UTAMA');
        $c = $this->odpUnderOlt('ODP-C3', 'ODC-3', 'OLT-LAIN');

        $incident = $this->incident(['location_odp_ids' => [$a->id, $b->id, $c->id]]);

        $this->assertSame('Wilayah OLT-UTAMA', $this->svc->label($incident));
    }

    public function test_cadangan_wilayah_dari_alamat_pelanggan(): void
    {
        $incident = $this->incident();

        $cust = Customer::factory()->create([
            'tenant_id' => $this->tenant->id,
            'address' => 'Blok 2, Ds. Kaliwungu Kidul',
        ]);
        $sub = Subscription::factory()->create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $cust->id,
        ]);
        OutageIncidentCustomer::create([
            'incident_id' => $incident->id,
            'customer_id' => $cust->id,
            'subscription_id' => $sub->id,
            'down_at' => now(),
        ]);

        $this->assertSame('Wilayah Kaliwungu Kidul', $this->svc->label($incident));
    }

    public function test_link_maps_maksimal_tiga(): void
    {
        $ids = [];
        foreach (['M1', 'M2', 'M3', 'M4'] as $i => $c) {
            $ids[] = $this->odpUnderOlt('ODP-'.$c, 'ODC-'.$i, 'OLT-X')->id;
        }
        $incident = $this->incident(['location_odp_ids' => $ids]);

        $links = $this->svc->mapLinks($incident);
        $this->assertCount(3, $links);
        $this->assertStringStartsWith('https://maps.google.com/?q=', $links[0]['url']);
    }

    public function test_map_points_kosong_bila_tanpa_odp(): void
    {
        $incident = $this->incident();
        $this->assertSame([], $this->svc->mapPoints($incident));
        // label jatuh ke scope_label bila tak ada wilayah/ODP.
        $this->assertSame('Gangguan area', $this->svc->label($incident));
    }

    // ---- v0.10.3 Nama Wilayah ----

    public function test_wilayah_pakai_region_name_bila_diisi(): void
    {
        // OLT bernama hostname tapi region_name diisi admin → pakai region_name.
        $odp = $this->odpUnderOlt('ODP-R1', 'ODC-PWG', 'c300.kaliwungu.bajastu.id', 'Kaliwungu');
        $incident = $this->incident([
            'scope_type' => OutageScopeType::Odp->value,
            'scope_key' => (string) $odp->id,
            'scope_label' => 'ODP ODP-R1',
        ]);

        $this->assertSame('ODP ODP-R1 · Jalur ODC-PWG · Wilayah Kaliwungu', $this->svc->label($incident));
    }

    public function test_hostname_olt_tidak_pernah_jadi_wilayah(): void
    {
        // OLT hanya punya hostname (region_name kosong) → bagian wilayah
        // dihilangkan; hostname TIDAK PERNAH muncul di label.
        $odp = $this->odpUnderOlt('ODP-R2', 'ODC-KELEP', 'c300.kaliwungu.bajastu.id', null);
        $incident = $this->incident([
            'scope_type' => OutageScopeType::Odp->value,
            'scope_key' => (string) $odp->id,
            'scope_label' => 'ODP ODP-R2',
        ]);

        $label = $this->svc->label($incident);
        $this->assertSame('ODP ODP-R2 · Jalur ODC-KELEP', $label);
        $this->assertStringNotContainsString('bajastu', $label);
        $this->assertStringNotContainsString('c300', $label);
    }

    public function test_wilayah_pakai_nama_olt_bila_bukan_hostname(): void
    {
        // Nama OLT bukan hostname (ada "-", tanpa titik domain) → dipakai apa adanya.
        $odp = $this->odpUnderOlt('ODP-R3', 'ODC-BMR', 'HSGQ-G02ID-BUMIREJA', null);
        $incident = $this->incident([
            'scope_type' => OutageScopeType::Odp->value,
            'scope_key' => (string) $odp->id,
            'scope_label' => 'ODP ODP-R3',
        ]);

        $this->assertSame('ODP ODP-R3 · Jalur ODC-BMR · Wilayah HSGQ-G02ID-BUMIREJA', $this->svc->label($incident));
    }

    // ---- v0.10.4 customerNoticeRegion ----

    public function test_customer_notice_region_alamat_tidak_terpotong_di_tengah_kata(): void
    {
        $incident = $this->incident();

        $cust = Customer::factory()->create([
            'tenant_id' => $this->tenant->id,
            'address' => 'Dusun Kaliadem Rt 002 Rw 002 Kel Kaliwungu Kec Kedungreja Cilacap Jawa Tengah',
        ]);
        $sub = Subscription::factory()->create([
            'tenant_id' => $this->tenant->id,
            'customer_id' => $cust->id,
        ]);
        OutageIncidentCustomer::create([
            'incident_id' => $incident->id,
            'customer_id' => $cust->id,
            'subscription_id' => $sub->id,
            'down_at' => now(),
        ]);

        $this->assertSame('Kaliwungu', $this->svc->customerNoticeRegion($incident));
    }

    public function test_customer_notice_region_fallback_lokasi_anda(): void
    {
        $incident = $this->incident();
        $this->assertSame('lokasi Anda', $this->svc->customerNoticeRegion($incident));
    }
}
