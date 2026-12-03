<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Nas;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\LinkStatusResolver;
use App\Services\Network\Outage\OutageSelfCheckService;
use App\Services\Network\Outage\OutageWanWriter;
use App\Services\Network\Outage\RadacctLinkReader;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Tests\Support\FakeGenieAcsClientService;
use Tests\Support\FakeOltSidecarClient;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\Support\FakeOutageWanWriter;
use Tests\Support\FakeRadacctLinkReader;
use Tests\TestCase;

/**
 * v0.10.1 PERBAIKAN EVALUATOR 2 — sidecar(probe)/GenieACS(CR)/RouterOS di-fake;
 * tak pernah menyentuh jaringan nyata. Urutan: /net/probe ke PORT CRU →
 * connection request GenieACS → router (hanya bila diduga down & belum down).
 */
class LinkStatusEvaluatorTest extends TestCase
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
        // Self-check tidak relevan untuk test klasifikasi VLAN 9 ini —
        // writer di-fake (nol jaringan) dan mode dipaksa off di evaluate().
        $this->app->instance(OutageWanWriter::class, new FakeOutageWanWriter);
    }

    private function evaluate(int $tenantId, string $mode = 'evaluate'): array
    {
        // Test ini menguji klasifikasi VLAN 9 (bukan self-check) → mode off.
        OutageSetting::forTenant($tenantId)->update(['selfcheck_mode' => 'off']);
        $probe = new RouterVlan9Probe($this->gateway);
        $evaluator = new LinkStatusEvaluator(
            $probe,
            $this->sidecar,
            $this->genie,
            new LinkStatusResolver,
            app(OutageSelfCheckService::class),
        );

        return $evaluator->evaluateTenant($tenantId, $mode);
    }

    private function nas(Tenant $tenant): Nas
    {
        return Nas::factory()->create([
            'tenant_id' => $tenant->id,
            'tr069_management_subnet' => '10.1.0.0/20',
            'mikrotik_ip' => '144.79.52.10',
        ]);
    }

    /**
     * Buat subscription + CPE. $genieId+$cruIp/$cruPort mengaktifkan jalur CRU
     * (probe & connection request); tanpa itu jalur jatuh ke mgmt_ip_last.
     */
    private function makeSub(Tenant $tenant, string $username, ?string $mgmtIp = null, ?string $genieId = null, ?string $cruIp = null, int $cruPort = 58000): Subscription
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST '.$username, 'phone_number' => $username]);
        $sub = Subscription::factory()->create([
            'customer_id' => $customer->id,
            'tenant_id' => $tenant->id,
            'status' => SubscriptionStatus::Active,
        ]);
        if ($mgmtIp !== null || $genieId !== null) {
            CpeDevice::factory()->create([
                'customer_id' => $customer->id,
                'tenant_id' => $tenant->id,
                'genieacs_device_id' => $genieId,
                'mgmt_mac' => 'AA:BB:CC:'.substr(md5($username), 0, 2).':11:22',
                'mgmt_ip_last' => $mgmtIp,
            ]);
            if ($genieId !== null) {
                $this->genie->cru[$genieId] = ['ip' => $cruIp ?? $mgmtIp, 'port' => $cruPort];
            }
        }

        return $sub;
    }

    private function up(string $u): array
    {
        return ['pppoe_up' => true, 'terminate_cause' => null, 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()];
    }

    private function down(string $terminate = 'User-Request'): array
    {
        return ['pppoe_up' => false, 'terminate_cause' => $terminate, 'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10', 'started_at' => now(), 'updated_at' => now()];
    }

    /** Bawa sub dari online → checking → lewat grace → terklasifikasi. */
    private function runPastGrace(Tenant $tenant, string $u, array $downState): void
    {
        $this->reader->history = array_values(array_unique([...$this->reader->history, $u]));
        $this->reader->latest[$u] = $this->up($u);
        $this->evaluate($tenant->id);
        $this->reader->latest[$u] = $downState;
        $this->evaluate($tenant->id);
        $this->travel(5)->minutes();
        $this->evaluate($tenant->id);
    }

    public function test_probe_up_yields_pppoe_issue_without_router_login(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->sidecar->results['10.1.0.50'] = ['tcp_ok' => true];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeCheck, $ls->status);
        $this->assertSame(Vlan9State::Up, $ls->vlan9_state);
        $this->assertSame('probe', $ls->vlan9_source);
        // Probe up → TIDAK login router & TIDAK connection request.
        $this->assertSame([], $this->gateway->batchCallsByNas);
        $this->assertSame(0, $this->genie->crCalls);
    }

    public function test_probe_targets_the_connection_request_url_port_not_7547(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50', 58000);
        $this->sidecar->results['10.1.0.50'] = ['tcp_ok' => true];

        $this->runPastGrace($tenant, 'u1', $this->down());

        // Port probe = port ConnectionRequestURL (58000), bukan default 7547.
        $this->assertArrayHasKey('10.1.0.50', $this->sidecar->lastPorts);
        $this->assertSame(58000, $this->sidecar->lastPorts['10.1.0.50']);
    }

    public function test_probe_silent_but_connection_request_up_yields_tr069_without_router_login(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        // Probe diam (default false), tapi connection request GenieACS sukses.
        $this->genie->crUp['OUI-X-u1'] = true;

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeCheck, $ls->status);
        $this->assertSame(Vlan9State::Up, $ls->vlan9_state);
        $this->assertSame('tr069', $ls->vlan9_source);
        // CR berhasil → TIDAK login router sama sekali.
        $this->assertSame([], $this->gateway->batchCallsByNas);
    }

    public function test_probe_and_connection_request_fail_uses_exactly_one_router_login_per_nas(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        for ($i = 1; $i <= 6; $i++) {
            $this->makeSub($tenant, "u{$i}", "10.1.0.5{$i}", "OUI-X-u{$i}", "10.1.0.5{$i}");
            $this->reader->history[] = "u{$i}";
            $this->reader->latest["u{$i}"] = $this->down();
            // probe diam + CR gagal (crUp default false).
        }

        $this->evaluate($tenant->id); // baseline: semua kandidat

        // Tepat SATU login router untuk NAS itu, meski 6 pelanggan diam.
        $this->assertSame(1, array_sum($this->gateway->batchCallsByNas));
    }

    public function test_arp_complete_yields_up_source_arp(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->gateway->arp = [['address' => '10.1.0.50', 'mac' => 'x', 'complete' => true, 'interface' => 'vlan9-TR069']];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeCheck, $ls->status);
        $this->assertSame('arp', $ls->vlan9_source);
        $this->assertSame(0, $this->gateway->batchArpPings);
    }

    public function test_probe_cr_silent_arp_ping_fail_yields_down(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->gateway->arp = [];
        $this->gateway->arpPingUp = [];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Down, $ls->status);
        $this->assertSame(Vlan9State::Down, $ls->vlan9_state);
        $this->assertSame('arp-ping', $ls->vlan9_source);
    }

    public function test_already_down_is_rechecked_without_router_login(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->gateway->arp = [];
        $this->gateway->arpPingUp = [];
        $this->runPastGrace($tenant, 'u1', $this->down()); // → down (router dipakai sekali)
        $this->assertSame(LinkStatus::Down, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        // Reset penghitung login, lewati jendela recheck, evaluate lagi.
        $this->gateway->batchCallsByNas = [];
        $this->travel(16)->minutes();
        $res = $this->evaluate($tenant->id);

        // Pelanggan yang SUDAH down dicek ulang HANYA via probe+CR — nol login.
        $this->assertSame([], $this->gateway->batchCallsByNas);
        $this->assertSame(0, $res['router_logins']);
        $this->assertSame(1, $res['probe_calls']);
    }

    public function test_already_down_recovers_via_probe_without_router(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->gateway->arp = [];
        $this->runPastGrace($tenant, 'u1', $this->down()); // down
        $this->assertSame(LinkStatus::Down, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        // Probe kini menjawab; travel recheck window.
        $this->sidecar->results['10.1.0.50'] = ['tcp_ok' => true];
        $this->gateway->batchCallsByNas = [];
        $this->travel(16)->minutes();
        $this->evaluate($tenant->id);

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeCheck, $ls->status);
        $this->assertSame('probe', $ls->vlan9_source);
        $this->assertSame([], $this->gateway->batchCallsByNas);
    }

    public function test_router_learns_mgmt_ip_from_lease_and_reprobes_next_cycle(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        // Tanpa genieacs_device_id → tak ada CRU; probe pakai mgmt_ip_last.
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $cpe = CpeDevice::where('customer_id', $sub->customer_id)->first();
        $mac = $cpe->mgmt_mac;
        // Lease menempatkan MAC itu di IP BARU 10.1.0.99; arp-ping gagal → down.
        $this->gateway->leases = [['address' => '10.1.0.99', 'mac' => $mac, 'status' => 'bound']];
        $this->gateway->arp = [];
        $this->gateway->arpPingUp = [];

        $this->runPastGrace($tenant, 'u1', $this->down());

        // mgmt_ip_last dipelajari dari lease (IP baru), bukan yang basi.
        $this->assertSame('10.1.0.99', $cpe->fresh()->mgmt_ip_last);

        // Siklus berikut: probe menargetkan IP baru 10.1.0.99 → pulih via probe.
        $this->sidecar->results['10.1.0.99'] = ['tcp_ok' => true];
        $this->travel(16)->minutes();
        $this->evaluate($tenant->id);

        $this->assertContains('10.1.0.99', $this->sidecar->lastIps);
        $this->assertSame(LinkStatus::PppoeCheck, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_no_candidates_means_zero_router_logins_and_zero_cr(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->reader->history = ['u1'];
        $this->reader->latest['u1'] = $this->up('u1');

        $res = $this->evaluate($tenant->id);

        $this->assertSame([], $this->gateway->batchCallsByNas);
        $this->assertSame(0, $res['router_logins']);
        $this->assertSame(0, $res['probe_calls']);
        $this->assertSame(0, $res['cr_calls']);
    }

    public function test_connection_request_capped_at_twenty_per_cycle(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        for ($i = 1; $i <= 25; $i++) {
            $this->makeSub($tenant, "u{$i}", '10.1.1.'.$i, "OUI-X-u{$i}", '10.1.1.'.$i);
            $this->reader->history[] = "u{$i}";
            $this->reader->latest["u{$i}"] = $this->down();
            // probe diam, CR gagal.
        }

        $res = $this->evaluate($tenant->id);

        // CR dibatasi 20 per siklus (sisanya siklus berikut).
        $this->assertSame(20, $res['cr_calls']);
        $this->assertSame(20, $this->genie->crCalls);
    }

    public function test_arp_ping_capped_at_twenty_per_cycle(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        for ($i = 1; $i <= 25; $i++) {
            // Tanpa genieacs → CR dilewati, langsung router (probe diam).
            $this->makeSub($tenant, "u{$i}", '10.1.1.'.$i);
            $this->reader->history[] = "u{$i}";
            $this->reader->latest["u{$i}"] = $this->down();
        }

        $res = $this->evaluate($tenant->id);

        $this->assertSame(20, $this->gateway->batchArpPings);
        $this->assertSame(20, $res['arp_pings']);
    }

    public function test_reclassify_not_before_recheck_window(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.50');
        $this->sidecar->results['10.1.0.50'] = ['tcp_ok' => true];
        $this->runPastGrace($tenant, 'u1', $this->down());
        $this->assertSame(LinkStatus::PppoeCheck, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        $callsBefore = $this->sidecar->probeCalls;
        $res = $this->evaluate($tenant->id);
        $this->assertSame(0, $res['probe_calls']);
        $this->assertSame($callsBefore, $this->sidecar->probeCalls);

        $this->travel(16)->minutes();
        $res = $this->evaluate($tenant->id);
        $this->assertSame(1, $res['probe_calls']);
    }

    public function test_unknown_mac_user_request_yields_suspect(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1'); // tanpa cpe/mgmt/genieacs
        $this->runPastGrace($tenant, 'u1', $this->down('User-Request'));

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Suspect, $ls->status);
        $this->assertSame(Vlan9State::Unknown, $ls->vlan9_state);
    }

    public function test_session_older_than_seven_days_yields_unmonitored(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $this->reader->history = ['u1'];
        $this->reader->latest['u1'] = [
            'pppoe_up' => false, 'terminate_cause' => 'User-Request',
            'nas_ip' => '172.23.195.6', 'nas_port_id' => 'vlan10',
            'started_at' => now()->subDays(8), 'updated_at' => now()->subDays(8),
        ];

        $this->evaluate($tenant->id);

        $this->assertSame(LinkStatus::Unmonitored, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_never_seen_yields_unmonitored(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1');
        $this->reader->history = [];
        $this->reader->latest = [];

        $this->evaluate($tenant->id);

        $this->assertSame(LinkStatus::Unmonitored, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_baseline_classifies_without_newly_troubled(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $this->reader->history = ['u1'];
        $this->reader->latest['u1'] = $this->down('User-Request');
        $this->gateway->arp = [];

        $res = $this->evaluate($tenant->id);

        $this->assertTrue($res['baseline']);
        $this->assertSame([], $res['newly_troubled']);
        $this->assertSame(LinkStatus::Down, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_target_ip_from_cru_wins_over_mgmt_ip_last(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        // mgmt_ip_last basi (10.1.0.50); CRU GenieACS menunjuk 10.1.0.99.
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50', 'OUI-X-u1', '10.1.0.99');
        $this->sidecar->results['10.1.0.99'] = ['tcp_ok' => true];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $this->assertContains('10.1.0.99', $this->sidecar->lastIps);
        $this->assertNotContains('10.1.0.50', $this->sidecar->lastIps);
        $this->assertSame(LinkStatus::PppoeCheck, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_learn_mgmt_mac_command_is_not_scheduled(): void
    {
        $events = collect(Schedule::events())
            ->map(fn ($e) => $e->command ?? '')
            ->filter(fn ($c) => str_contains((string) $c, 'outage:'));

        $this->assertTrue($events->contains(fn ($c) => str_contains($c, 'outage:evaluate')));
        $this->assertFalse(
            $events->contains(fn ($c) => str_contains($c, 'outage:learn-mgmt-mac')),
            'outage:learn-mgmt-mac TIDAK boleh dijadwalkan di EVALUATOR 2.'
        );
    }
}
