<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\Vlan9State;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\Nas;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\LinkStatusEvaluator;
use App\Services\Network\Outage\RadacctLinkReader;
use App\Services\Network\Outage\RouterVlan9Probe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\FakeOltSidecarClient;
use Tests\Support\FakeOutageRouterOsGateway;
use Tests\Support\FakeRadacctLinkReader;
use Tests\TestCase;

/**
 * v0.10.1 PERBAIKAN EVALUATOR — sidecar(probe)/RouterOS di-fake; tak pernah
 * menyentuh jaringan nyata. Target IP = cache lease by mgmt_mac → fallback
 * mgmt_ip_last (di test tanpa cache → pakai mgmt_ip_last).
 */
class LinkStatusEvaluatorTest extends TestCase
{
    use RefreshDatabase;

    private FakeRadacctLinkReader $reader;

    private FakeOutageRouterOsGateway $gateway;

    private FakeOltSidecarClient $sidecar;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new FakeRadacctLinkReader;
        $this->app->instance(RadacctLinkReader::class, $this->reader);
        $this->gateway = new FakeOutageRouterOsGateway;
        $this->sidecar = new FakeOltSidecarClient;
    }

    private function evaluate(int $tenantId): array
    {
        $probe = new RouterVlan9Probe($this->gateway);

        return (new LinkStatusEvaluator($probe, $this->sidecar))->evaluateTenant($tenantId);
    }

    private function nas(Tenant $tenant): Nas
    {
        return Nas::factory()->create([
            'tenant_id' => $tenant->id,
            'tr069_management_subnet' => '10.1.0.0/20',
            'mikrotik_ip' => '144.79.52.10',
        ]);
    }

    private function makeSub(Tenant $tenant, string $username, ?string $mgmtIp = null): Subscription
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST '.$username, 'phone_number' => $username]);
        $sub = Subscription::factory()->create([
            'customer_id' => $customer->id,
            'tenant_id' => $tenant->id,
            'status' => SubscriptionStatus::Active,
        ]);
        if ($mgmtIp !== null) {
            CpeDevice::factory()->create([
                'customer_id' => $customer->id,
                'tenant_id' => $tenant->id,
                'mgmt_mac' => 'AA:BB:CC:'.substr(md5($username), 0, 2).':11:22',
                'mgmt_ip_last' => $mgmtIp,
            ]);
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
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $this->sidecar->results['10.1.0.50'] = ['icmp_ok' => true];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeIssue, $ls->status);
        $this->assertSame(Vlan9State::Up, $ls->vlan9_state);
        // Probe up → TIDAK login router sama sekali.
        $this->assertSame([], $this->gateway->batchCallsByNas);
    }

    public function test_probe_silent_but_arp_complete_yields_up(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        // probe diam (default false), tapi ARP complete di router.
        $this->gateway->arp = [['address' => '10.1.0.50', 'mac' => 'x', 'complete' => true, 'interface' => 'vlan9-TR069']];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::PppoeIssue, $ls->status);
        $this->assertSame(Vlan9State::Up, $ls->vlan9_state);
        // ARP complete → tanpa arp-ping.
        $this->assertSame(0, $this->gateway->batchArpPings);
    }

    public function test_probe_silent_no_lease_arp_ping_fail_yields_down(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        // probe diam, tak ada ARP complete, arp-ping gagal.
        $this->gateway->arp = [];
        $this->gateway->arpPingUp = [];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Down, $ls->status);
        $this->assertSame(Vlan9State::Down, $ls->vlan9_state);
    }

    public function test_no_candidates_means_zero_router_logins(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        // Selalu up → tak pernah jadi kandidat.
        $this->reader->history = ['u1'];
        $this->reader->latest['u1'] = $this->up('u1');

        $res = $this->evaluate($tenant->id);

        $this->assertSame([], $this->gateway->batchCallsByNas);
        $this->assertSame(0, $res['router_logins']);
        $this->assertSame(0, $res['probe_calls']);
    }

    public function test_at_most_one_router_login_per_nas_per_cycle(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        for ($i = 1; $i <= 6; $i++) {
            $this->makeSub($tenant, "u{$i}", "10.1.0.5{$i}");
            $this->reader->history[] = "u{$i}";
            $this->reader->latest["u{$i}"] = $this->down();
        }
        // Semua probe diam → semua perlu cadangan router (satu NAS).
        $this->evaluate($tenant->id); // baseline: semua jadi kandidat

        // Tepat SATU panggilan batch untuk NAS itu.
        $this->assertSame(1, array_sum($this->gateway->batchCallsByNas));
    }

    public function test_arp_ping_capped_at_twenty_per_cycle(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        for ($i = 1; $i <= 25; $i++) {
            $ip = '10.1.1.'.$i;
            $this->makeSub($tenant, "u{$i}", $ip);
            $this->reader->history[] = "u{$i}";
            $this->reader->latest["u{$i}"] = $this->down();
        }
        // probe diam, tak ada ARP complete → semua butuh arp-ping.
        $res = $this->evaluate($tenant->id);

        $this->assertSame(20, $this->gateway->batchArpPings);
        $this->assertSame(20, $res['arp_pings']);
    }

    public function test_reclassify_not_before_recheck_window(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $this->sidecar->results['10.1.0.50'] = ['icmp_ok' => true];
        $this->runPastGrace($tenant, 'u1', $this->down()); // → pppoe_issue, vlan9_checked_at set
        $this->assertSame(LinkStatus::PppoeIssue, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);

        $callsBefore = $this->sidecar->probeCalls;
        // Evaluate lagi langsung: belum due (recheck 15m) → bukan kandidat.
        $res = $this->evaluate($tenant->id);
        $this->assertSame(0, $res['probe_calls']);
        $this->assertSame($callsBefore, $this->sidecar->probeCalls);

        // Setelah 16 menit → due recheck → kandidat lagi (probe dipanggil).
        $this->travel(16)->minutes();
        $res = $this->evaluate($tenant->id);
        $this->assertSame(1, $res['probe_calls']);
    }

    public function test_unknown_mac_user_request_yields_suspect(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1'); // tanpa cpe/mgmt_mac
        $this->runPastGrace($tenant, 'u1', $this->down('User-Request'));

        $ls = CustomerLinkState::where('subscription_id', $sub->id)->first();
        $this->assertSame(LinkStatus::Suspect, $ls->status);
        $this->assertSame(Vlan9State::Unknown, $ls->vlan9_state);
    }

    public function test_unknown_mac_lost_carrier_yields_suspect(): void
    {
        $tenant = Tenant::factory()->create();
        $sub = $this->makeSub($tenant, 'u1');
        $this->runPastGrace($tenant, 'u1', $this->down('Lost-Carrier'));

        $this->assertSame(LinkStatus::Suspect, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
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

    public function test_baseline_classifies_without_checking_and_without_newly_troubled(): void
    {
        $tenant = Tenant::factory()->create();
        $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50');
        $this->reader->history = ['u1'];
        $this->reader->latest['u1'] = $this->down('User-Request');
        $this->gateway->arp = [];  // probe diam, arp-ping gagal → down

        $res = $this->evaluate($tenant->id);

        $this->assertTrue($res['baseline']);
        $this->assertSame([], $res['newly_troubled']); // baseline tak pernah newly
        $this->assertSame(LinkStatus::Down, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }

    public function test_target_ip_resolved_from_cached_lease_by_mac_over_stale_mgmt_ip(): void
    {
        $tenant = Tenant::factory()->create();
        $nas = $this->nas($tenant);
        $sub = $this->makeSub($tenant, 'u1', '10.1.0.50'); // mgmt_ip_last basi
        $mac = CpeDevice::where('customer_id', $sub->customer_id)->first()->mgmt_mac;

        // Cache lease (seperti ditulis MgmtMacLearner): MAC kini di 10.1.0.99.
        Cache::put("outage:leases:{$nas->id}", [
            ['address' => '10.1.0.99', 'mac' => $mac, 'host_name' => 'ata', 'status' => 'bound', 'last_seen' => '10s'],
        ], now()->addMinutes(12));

        // Probe up HANYA untuk IP terkini dari lease (10.1.0.99), bukan yang basi.
        $this->sidecar->results['10.1.0.99'] = ['icmp_ok' => true];

        $this->runPastGrace($tenant, 'u1', $this->down());

        $this->assertContains('10.1.0.99', $this->sidecar->lastIps);
        $this->assertSame(LinkStatus::PppoeIssue, CustomerLinkState::where('subscription_id', $sub->id)->first()->status);
    }
}
