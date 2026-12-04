<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageSelfcheckAction;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Network\Outage\OutageSelfCheckService;
use App\Services\Network\Outage\OutageWanWriter;
use App\Services\Network\RadiusCredentialService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeOutageWanWriter;
use Tests\TestCase;

/**
 * v0.10.2 — self-check PPPoE. OutageWanWriter di-fake (nol jaringan). Koneksi
 * `radius` di-remap ke sqlite in-memory (pola RadcheckWriterServiceTest) untuk
 * radcheck/radpostauth.
 */
class OutageSelfCheckServiceTest extends TestCase
{
    use RefreshDatabase;

    private FakeOutageWanWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.radius' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::connection('radius')->statement('CREATE TABLE radcheck (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, attribute TEXT, op TEXT, value TEXT)');
        DB::connection('radius')->statement('CREATE TABLE radreply (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, attribute TEXT, op TEXT, value TEXT)');
        DB::connection('radius')->statement('CREATE TABLE radpostauth (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, pass TEXT, reply TEXT, authdate TEXT)');

        $this->writer = new FakeOutageWanWriter;
        $this->app->instance(OutageWanWriter::class, $this->writer);
    }

    private function service(): OutageSelfCheckService
    {
        return new OutageSelfCheckService($this->writer, app(RadiusCredentialService::class));
    }

    /** @return array{0: Tenant, 1: Customer, 2: Subscription, 3: CpeDevice} */
    private function make(string $username, string $nasIp = '172.23.195.6', string $mfr = 'ZICG', bool $withRadcheck = true): array
    {
        $tenant = Tenant::factory()->create();
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TEST '.$username, 'phone_number' => $username]);
        $sub = Subscription::factory()->create(['customer_id' => $customer->id, 'tenant_id' => $tenant->id, 'status' => SubscriptionStatus::Active]);
        $cpe = CpeDevice::factory()->create([
            'customer_id' => $customer->id, 'tenant_id' => $tenant->id,
            'genieacs_device_id' => $mfr.'-M22X-'.strtoupper($username),
            'manufacturer' => $mfr,
        ]);
        if ($withRadcheck) {
            DB::connection('radius')->table('radcheck')->insert(['username' => $username, 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'secretpass']);
        }

        return [$tenant, $customer, $sub, $cpe];
    }

    private function prev(Tenant $t, Customer $c, Subscription $s, string $nasIp, array $extra = []): CustomerLinkState
    {
        // Service hanya MEMBACA prev (persist dilakukan evaluator) → unsaved.
        return new CustomerLinkState(array_merge([
            'tenant_id' => $t->id, 'customer_id' => $c->id, 'subscription_id' => $s->id,
            'pppoe_username' => $c->phone_number, 'pppoe_up' => false, 'nas_ip' => $nasIp,
            'status' => LinkStatus::PppoeCheck->value,
        ], $extra));
    }

    private function runCheck(Tenant $t, Customer $c, Subscription $s, CpeDevice $cpe, string $mode, ?CustomerLinkState $prev, bool $pppoeUp = false, bool $inMass = false): array
    {
        $setting = OutageSetting::forTenant($t->id);
        $setting->update(['selfcheck_mode' => $mode]);

        return $this->service()->process($t->id, $s, $c, $cpe, ['prev' => $prev, 'pppoe_up' => $pppoeUp, 'in_mass_incident' => $inMass], $setting);
    }

    public function test_verified_connected_yields_online_external_without_write(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u1');
        $this->writer->reads[$cpe->genieacs_device_id] = ['connected' => true, 'has_ip' => true, 'external_ip' => '10.1.130.9', 'status' => 'Connected'];

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(LinkStatus::OnlineExternal, $res['status']);
        $this->assertSame('external', $res['pppoe_source']);
        $this->assertSame([], $this->writer->writes);
        $this->assertSame(1, OutageSelfcheckAction::where('result', 'success')->where('step', 'verify')->count());
    }

    public function test_simulasi_records_intent_with_zero_writes(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u2');
        // default fake read = not connected, Connecting.
        $res = $this->runCheck($t, $c, $s, $cpe, 'simulasi', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(LinkStatus::PppoeIssue, $res['status']);
        $this->assertSame('simulated', $res['selfcheck_state']);
        $this->assertSame([], $this->writer->writes, 'Simulasi TIDAK boleh menulis ke modem.');
        $this->assertSame(1, OutageSelfcheckAction::where('mode', 'simulasi')->where('result', 'simulated')->count());
    }

    public function test_otomatis_repush_credentials_and_logs(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u3');
        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(1, $this->writer->repushCalls);
        $this->assertSame('repaired_pending_verify', $res['selfcheck_state']);
        $this->assertSame(1, OutageSelfcheckAction::where('mode', 'otomatis')->where('step', 'repush_credentials')->where('result', 'success')->count());
        $this->assertDatabaseHas('cpe_action_logs', ['action_type' => 'outage_selfcheck_repush_credentials']);
    }

    public function test_mixradius_customer_routed_to_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u4', '172.23.195.2');
        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.2'));

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
        $this->assertSame([], $this->writer->writes);
        $this->assertStringContainsStringIgnoringCase('MixRadius', OutageSelfcheckAction::where('result', 'skipped')->first()->reason);
    }

    public function test_wan_missing_ctcom_recreates(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u5');
        $this->writer->reads[$cpe->genieacs_device_id] = ['wan_present' => false, 'path' => null, 'connected' => false, 'has_ip' => false];
        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(1, $this->writer->recreateCalls);
        $this->assertSame(0, $this->writer->repushCalls);
        $this->assertSame(1, OutageSelfcheckAction::where('step', 'recreate_wan')->where('result', 'success')->count());
    }

    public function test_non_ctcom_vendor_routed_to_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u6', '172.23.195.6', 'HWTC');
        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
        $this->assertSame([], $this->writer->writes);
    }

    public function test_cooldown_defers_without_write(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u7');
        OutageSelfcheckAction::create(['tenant_id' => $t->id, 'cpe_device_id' => $cpe->id, 'mode' => 'otomatis', 'step' => 'repush_credentials', 'result' => 'success', 'created_at' => now()->subHours(1)]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame('rate_limited', $res['selfcheck_state']);
        $this->assertSame(0, $this->writer->repushCalls);
    }

    public function test_per_hour_cap_defers(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u8');
        $setting = OutageSetting::forTenant($t->id);
        $setting->update(['selfcheck_mode' => 'otomatis', 'selfcheck_max_per_hour' => 1]);
        // Satu aksi otomatis DEVICE LAIN dalam 1 jam (cap per tenant), tapi
        // cooldown device ini belum kena (device berbeda).
        OutageSelfcheckAction::create(['tenant_id' => $t->id, 'cpe_device_id' => null, 'mode' => 'otomatis', 'step' => 'repush_credentials', 'result' => 'success', 'created_at' => now()->subMinutes(5)]);

        $res = $this->service()->process($t->id, $s, $c, $cpe, ['prev' => $this->prev($t, $c, $s, '172.23.195.6'), 'pppoe_up' => false, 'in_mass_incident' => false], $setting);

        $this->assertSame('rate_limited', $res['selfcheck_state']);
        $this->assertSame(0, $this->writer->repushCalls);
    }

    public function test_mass_incident_routes_to_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u9');
        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'), inMass: true);

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
        $this->assertSame(0, $this->writer->repushCalls);
    }

    public function test_cr_202_retries_then_manual_at_third(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u10');
        $this->writer->reads[$cpe->genieacs_device_id] = ['verified' => false, 'http' => 202];

        $res1 = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));
        $this->assertSame(LinkStatus::PppoeCheck, $res1['status']);
        $this->assertSame(1, $res1['selfcheck_attempts']);

        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['selfcheck_attempts' => 2]);
        $res3 = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $prev);
        $this->assertSame(LinkStatus::SelfcheckManual, $res3['status']);
        $this->assertSame(0, $this->writer->repushCalls, 'Tidak ada tulis saat belum terverifikasi.');
    }

    public function test_reverify_success_when_radacct_up(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u11');
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['selfcheck_state' => 'repaired_pending_verify', 'selfcheck_last_attempt_at' => now()->subMinutes(10)]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $prev, pppoeUp: true);

        $this->assertSame(LinkStatus::Online, $res['status']);
        $this->assertSame('radacct', $res['pppoe_source']);
    }

    public function test_reverify_failure_routes_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u12');
        // Modem masih tak tersambung pasca-perbaikan.
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['selfcheck_state' => 'repaired_pending_verify', 'selfcheck_last_attempt_at' => now()->subMinutes(10)]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $prev, pppoeUp: false);

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
    }

    public function test_reverify_waits_until_window(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u13');
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['selfcheck_state' => 'repaired_pending_verify', 'selfcheck_last_attempt_at' => now()->subMinute()]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $prev);

        $this->assertSame(0, $res['cr_used'], 'Belum lewat jendela verify → tanpa CR.');
        $this->assertSame('repaired_pending_verify', $res['selfcheck_state']);
    }

    public function test_excluded_customer_routed_to_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u14');
        config(['services.outage.selfcheck_excluded_customers' => [$c->id]]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
        $this->assertSame(0, $this->writer->repushCalls);
    }

    public function test_never_reboots_automatically(): void
    {
        [$t, $c, $s, $cpe] = $this->make('u15');
        $this->runCheck($t, $c, $s, $cpe, 'otomatis', $this->prev($t, $c, $s, '172.23.195.6'));

        $this->assertSame(0, OutageSelfcheckAction::where('step', 'reboot_manual')->count());
    }

    // --- v0.10.2.1 LANGKAH 3 histeresis 200/202 ---

    /** Satu CR 202 (<3) MEMPERTAHANKAN status sebelumnya — tak pindah grup. */
    public function test_single_202_keeps_previous_status_and_counts(): void
    {
        [$t, $c, $s, $cpe] = $this->make('h1');
        $this->writer->reads[$cpe->genieacs_device_id] = ['verified' => false, 'http' => 202];
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['status' => LinkStatus::PppoeIssue->value, 'selfcheck_attempts' => 0]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'simulasi', $prev);

        $this->assertSame(LinkStatus::PppoeIssue, $res['status']);
        $this->assertSame(1, $res['selfcheck_attempts']);
        $this->assertArrayHasKey('selfcheck_last_attempt_at', $res);
        $this->assertSame([], $this->writer->writes);
    }

    /** 202 TIDAK menurunkan online_external. */
    public function test_202_does_not_demote_online_external(): void
    {
        [$t, $c, $s, $cpe] = $this->make('h2');
        $this->writer->reads[$cpe->genieacs_device_id] = ['verified' => false, 'http' => 202];
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['status' => LinkStatus::OnlineExternal->value, 'selfcheck_attempts' => 1]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'simulasi', $prev);

        $this->assertSame(LinkStatus::OnlineExternal, $res['status']);
        $this->assertSame(2, $res['selfcheck_attempts']);
    }

    /** 3 CR 202 BERURUTAN → selfcheck_manual. */
    public function test_three_consecutive_202_becomes_selfcheck_manual(): void
    {
        [$t, $c, $s, $cpe] = $this->make('h3');
        $this->writer->reads[$cpe->genieacs_device_id] = ['verified' => false, 'http' => 202];
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['status' => LinkStatus::PppoeIssue->value, 'selfcheck_attempts' => 2]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'simulasi', $prev);

        $this->assertSame(LinkStatus::SelfcheckManual, $res['status']);
        $this->assertSame(3, $res['selfcheck_attempts']);
        $this->assertSame('unverifiable', $res['selfcheck_state']);
    }

    /** CR 200 me-RESET hitungan 202 (manual → issue dengan attempts=0). */
    public function test_cr_200_resets_the_202_counter(): void
    {
        [$t, $c, $s, $cpe] = $this->make('h4');
        // 200 terverifikasi, tidak tersambung → pppoe_issue (eligible CT-COM).
        $this->writer->reads[$cpe->genieacs_device_id] = ['verified' => true, 'connected' => false, 'has_ip' => false];
        $prev = $this->prev($t, $c, $s, '172.23.195.6', ['status' => LinkStatus::SelfcheckManual->value, 'selfcheck_attempts' => 2]);

        $res = $this->runCheck($t, $c, $s, $cpe, 'simulasi', $prev);

        $this->assertSame(LinkStatus::PppoeIssue, $res['status']);
        $this->assertSame(0, $res['selfcheck_attempts']);
        $this->assertArrayHasKey('selfcheck_last_attempt_at', $res);
    }
}
