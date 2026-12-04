<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Nas;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\GenieAcsClientService;
use App\Services\Network\OltSidecarClient;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\LinkStatusResolver;
use App\Services\Network\Outage\OutageSelfCheckService;
use App\Services\Network\Outage\OutageWanWriter;
use App\Services\Network\Outage\RadacctLinkReader;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeGenieAcsClientService;
use Tests\Support\FakeOltSidecarClient;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\Support\FakeOutageWanWriter;
use Tests\Support\FakeRadacctLinkReader;
use Tests\TestCase;

/**
 * v0.10.2 — sweep VLAN 9 (mode='sweep'): probe SEMUA pelanggan ber-CRU, penentu
 * Down, router hanya untuk dugaan down BARU (satu sesi per NAS).
 */
class OutageVlan9SweepTest extends TestCase
{
    use RefreshDatabase;

    private FakeRadacctLinkReader $reader;

    private FakeOutageRouterOsGateway $gateway;

    private FakeOltSidecarClient $sidecar;

    private FakeGenieAcsClientService $genie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new FakeRadacctLinkReader;
        $this->app->instance(RadacctLinkReader::class, $this->reader);
        $this->gateway = new FakeOutageRouterOsGateway;
        $this->sidecar = new FakeOltSidecarClient;
        $this->genie = new FakeGenieAcsClientService;
        $this->app->instance(OutageWanWriter::class, new FakeOutageWanWriter);
    }

    private function sweep(int $tenantId): array
    {
        OutageSetting::forTenant($tenantId)->update(['selfcheck_mode' => 'off']);
        $probe = new RouterVlan9Probe($this->gateway);

        return (new LinkStatusEvaluator($probe, $this->sidecar, $this->genie, new LinkStatusResolver, app(OutageSelfCheckService::class)))
            ->evaluateTenant($tenantId, 'sweep');
    }

    private function nas(Tenant $tenant, string $ip = '144.79.52.10'): Nas
    {
        return Nas::factory()->create(['tenant_id' => $tenant->id, 'tr069_management_subnet' => '10.1.0.0/20', 'mikrotik_ip' => $ip]);
    }

    private function makeSub(Tenant $tenant, string $u, string $cruIp, string $genieId): Subscription
    {
        $c = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST '.$u, 'phone_number' => $u]);
        $s = Subscription::factory()->create(['customer_id' => $c->id, 'tenant_id' => $tenant->id, 'status' => SubscriptionStatus::Active]);
        CpeDevice::factory()->create(['customer_id' => $c->id, 'tenant_id' => $tenant->id, 'genieacs_device_id' => $genieId, 'mgmt_ip_last' => $cruIp]);
        $this->genie->cru[$genieId] = ['ip' => $cruIp, 'port' => 58000];

        return $s;
    }

    public function test_unmonitored_with_cru_probe_up_becomes_online_vlan9(): void
    {
        $t = Tenant::factory()->create();
        $this->nas($t);
        $s = $this->makeSub($t, 'u1', '10.1.0.11', 'G-1'); // tanpa radacct history
        $this->sidecar->results['10.1.0.11'] = ['tcp_ok' => true];

        $this->sweep($t->id);

        $ls = CustomerLinkState::where('subscription_id', $s->id)->first();
        $this->assertSame(LinkStatus::OnlineVlan9, $ls->status);
        $this->assertSame(0, array_sum($this->gateway->batchCallsByNas), 'Tidak login router untuk yang terjawab probe.');
    }

    public function test_silent_but_cr_up_no_router(): void
    {
        $t = Tenant::factory()->create();
        $this->nas($t);
        $s = $this->makeSub($t, 'u2', '10.1.0.12', 'G-2');
        $this->reader->history = ['u2'];
        $this->reader->latest['u2'] = ['pppoe_up' => false, 'terminate_cause' => 'User-Request', 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()];
        // probe diam, CR sukses.
        $this->genie->crUp['G-2'] = true;

        $this->sweep($t->id);

        $ls = CustomerLinkState::where('subscription_id', $s->id)->first();
        $this->assertSame('tr069', $ls->vlan9_source);
        $this->assertSame(LinkStatus::PppoeCheck, $ls->status); // radacct down + vlan9 up
        $this->assertSame(0, array_sum($this->gateway->batchCallsByNas), 'CR sukses → tanpa router.');
    }

    public function test_new_suspected_down_one_router_login_per_nas(): void
    {
        $t = Tenant::factory()->create();
        $this->nas($t);
        // Dua pelanggan NAS sama, sebelumnya Online, kini radacct down, probe+CR gagal.
        foreach (['a' => '10.1.0.21', 'b' => '10.1.0.22'] as $u => $ip) {
            $s = $this->makeSub($t, $u, $ip, 'G-'.$u);
            $this->reader->history[] = $u;
            $this->reader->latest[$u] = ['pppoe_up' => false, 'terminate_cause' => 'User-Request', 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()];
            CustomerLinkState::withoutGlobalScopes()->create(['tenant_id' => $t->id, 'customer_id' => $s->customer_id, 'subscription_id' => $s->id, 'pppoe_username' => $u, 'pppoe_up' => false, 'nas_ip' => '172.23.195.6', 'status' => LinkStatus::Online->value]);
        }
        // probe diam, CR 202 (down), arp-ping gagal → down.
        $this->sweep($t->id);

        $this->assertSame(1, array_sum($this->gateway->batchCallsByNas), 'Tepat satu sesi router per NAS.');
    }

    public function test_already_down_no_router(): void
    {
        $t = Tenant::factory()->create();
        $this->nas($t);
        $s = $this->makeSub($t, 'd1', '10.1.0.31', 'G-d1');
        $this->reader->history = ['d1'];
        $this->reader->latest['d1'] = ['pppoe_up' => false, 'terminate_cause' => 'User-Request', 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()];
        CustomerLinkState::withoutGlobalScopes()->create(['tenant_id' => $t->id, 'customer_id' => $s->customer_id, 'subscription_id' => $s->id, 'pppoe_username' => 'd1', 'pppoe_up' => false, 'nas_ip' => '172.23.195.6', 'status' => LinkStatus::Down->value, 'vlan9_state' => 'down']);

        $this->sweep($t->id);

        $this->assertSame(0, array_sum($this->gateway->batchCallsByNas), 'Sudah down → tanpa router.');
        $ls = CustomerLinkState::where('subscription_id', $s->id)->first();
        $this->assertSame(LinkStatus::Down, $ls->status);
    }

    /**
     * v0.10.2.1: self-gate command jalan sekali per interval LALU jalan LAGI
     * setelah interval lewat — BUKAN skip selamanya (regresi bug Carbon diff
     * bertanda: now()->diffInMinutes($lastMasaLalu) negatif → selalu < interval).
     */
    public function test_scheduled_gate_runs_again_after_interval_not_skipped_forever(): void
    {
        $t = Tenant::factory()->create();
        $this->nas($t);
        $s = $this->makeSub($t, 'g1', '10.1.0.41', 'G-g1');
        $this->sidecar->results['10.1.0.41'] = ['tcp_ok' => true];
        OutageSetting::forTenant($t->id)->update(['selfcheck_mode' => 'off', 'vlan9_sweep_minutes' => 5]);

        // Command membangun service via app() → bind fake.
        $this->app->instance(OltSidecarClient::class, $this->sidecar);
        $this->app->instance(GenieAcsClientService::class, $this->genie);
        $this->app->instance(RouterVlan9Probe::class, new RouterVlan9Probe($this->gateway));
        Cache::flush();

        // Run 1: gate terbuka ($last null) → jalan.
        Artisan::call('outage:vlan9-sweep');
        $t1 = CustomerLinkState::where('subscription_id', $s->id)->first()->vlan9_checked_at?->toDateTimeString();
        $this->assertNotNull($t1);

        // Run 2 dalam interval (+2 mnt) → skip (tak update).
        $this->travel(2)->minutes();
        Artisan::call('outage:vlan9-sweep');
        $t2 = CustomerLinkState::where('subscription_id', $s->id)->first()->vlan9_checked_at?->toDateTimeString();
        $this->assertSame($t1, $t2, 'Dalam interval → sweep terjadwal skip.');

        // Run 3 setelah interval lewat (+5 mnt lagi) → jalan LAGI.
        $this->travel(5)->minutes();
        Artisan::call('outage:vlan9-sweep');
        $t3 = CustomerLinkState::where('subscription_id', $s->id)->first()->vlan9_checked_at?->toDateTimeString();
        $this->assertNotSame($t1, $t3, 'Setelah interval lewat → sweep jalan lagi (bukan skip selamanya).');
    }
}
