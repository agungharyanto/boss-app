<?php

namespace Tests\Feature\Outage;

use App\Enums\CustomerStatus;
use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Enums\WhatsappSessionStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappMessageTemplate;
use App\Models\WhatsappSession;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Network\Outage\OutageCustomerNotifier;
use App\Support\WhatsappPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * v0.10.4 — OutageCustomerNotifier: mode off/uji/aktif, kelayakan (down saja),
 * eksklusi, batas, dedup, started→updated→resolved, customer_notified_at, dan
 * kiriman insiden TEST hanya ke nomor uji.
 */
class OutageCustomerNotifierTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_NUMBER = '087800004939';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 6, 3, 0, 0, 'Asia/Jakarta')); // malam → buktikan urgent lolos
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function notifier(): OutageCustomerNotifier
    {
        return app(OutageCustomerNotifier::class);
    }

    private function tenant(string $mode, array $settingOverrides = [], array $wodsOverrides = []): Tenant
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(array_merge(['customer_notify_mode' => $mode], $settingOverrides));
        WorkOrderDispatchSettings::forTenant($tenant->id)->update(array_merge([
            'customer_auto_notify_enabled' => true,
            'invoice_pdf_test_mode_enabled' => false,
            'invoice_pdf_test_recipient' => self::TEST_NUMBER,
        ], $wodsOverrides));
        WhatsappSession::factory()->create([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => WhatsappSessionStatus::Connected,
        ]);
        foreach ([
            WhatsappEventType::OutageCustomerNotice->value => 'Perbaikan di {region}, selesai pukul {eta}. {customer_name} — {company_name} CS {cs_number}',
            WhatsappEventType::OutageCustomerNoticeUpdated->value => 'Update {region}, ETA pukul {eta}. {customer_name} — {company_name}',
            WhatsappEventType::OutageCustomerNoticeResolved->value => 'Selesai {region}. {customer_name} — {company_name} CS {cs_number}',
        ] as $event => $content) {
            WhatsappMessageTemplate::create([
                'tenant_id' => $tenant->id, 'reseller_id' => null,
                'event_type' => $event, 'content' => $content, 'is_active' => true,
            ]);
        }

        return $tenant;
    }

    private function incident(Tenant $tenant, bool $held = false, int $etaMinutes = 30): OutageIncident
    {
        return OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'G'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'scope_type' => OutageScopeType::Nas->value,
            'scope_key' => 'nas-1',
            'scope_label' => 'NAS uji',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'held' => $held,
            'affected_count' => 0,
            'opened_at' => now(),
            'eta_at' => now()->addMinutes($etaMinutes),
            'group_state' => OutageGroupState::Working->value,
        ]);
    }

    private function member(Tenant $tenant, OutageIncident $incident, string $status = 'down', array $customerOverrides = []): Customer
    {
        $customer = Customer::factory()->create(array_merge([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => CustomerStatus::Aktif,
            'phone_number' => '08'.random_int(1000000000, 1999999999),
        ], $customerOverrides));
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'reseller_id' => null]);
        CustomerLinkState::create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => $status,
        ]);
        OutageIncidentCustomer::create([
            'incident_id' => $incident->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'down_at' => now(),
        ]);

        return $customer;
    }

    // ── mode off ──────────────────────────────────────────────────────────

    public function test_mode_off_tidak_melakukan_apa_pun(): void
    {
        $tenant = $this->tenant('off');
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');

        $this->assertSame(0, OutageCustomerNotification::count());
        $this->assertSame(0, WhatsappMessageLog::count());
        $this->assertNull($incident->fresh()->customer_notified_at);
    }

    // ── mode uji: insiden nyata = simulasi ─────────────────────────────────

    public function test_mode_uji_insiden_nyata_disimulasikan_tanpa_kirim(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');

        $this->assertSame(2, OutageCustomerNotification::where('decision', 'simulated')->count());
        $this->assertSame(0, WhatsappMessageLog::count()); // nol kirim nyata
        $this->assertNotNull($incident->fresh()->customer_notified_at); // started pertama mengunci
    }

    // ── mode uji: insiden TEST = kirim ke nomor uji, maks 3, awalan [UJI → …] ─

    public function test_mode_uji_insiden_test_kirim_ke_nomor_uji_maks_tiga(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant, held: true);
        // 4 anggota (status apa pun — TEST dianggap down).
        for ($i = 0; $i < 4; $i++) {
            $this->member($tenant, $incident, status: 'online');
        }

        $this->notifier()->handle($incident, 'working');

        $logs = WhatsappMessageLog::all();
        $this->assertCount(3, $logs); // test_max_per_incident default 3
        foreach ($logs as $log) {
            $this->assertSame(WhatsappEventType::OutageCustomerNotice, $log->event_type);
            $this->assertTrue($log->is_test);
            // Kirim HANYA ke nomor uji (bukan nomor pelanggan).
            $this->assertStringContainsString('4939', $log->phone_number);
            $this->assertStringStartsWith('[UJI → ', $log->rendered_content);
        }
        $this->assertSame(3, OutageCustomerNotification::where('decision', 'sent')->count());
        $this->assertSame(1, OutageCustomerNotification::where('decision', 'skipped')->count()); // batas
    }

    // ── mode aktif: diblok gerbang saat Notifikasi Otomatis OFF ────────────

    public function test_mode_aktif_diblok_saat_notifikasi_otomatis_off(): void
    {
        $tenant = $this->tenant('aktif', wodsOverrides: ['customer_auto_notify_enabled' => false]);
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');

        $this->assertSame(0, WhatsappMessageLog::count());
        $notif = OutageCustomerNotification::first();
        $this->assertSame('skipped', $notif->decision);
        $this->assertStringContainsString('OFF', (string) $notif->reason);
    }

    public function test_mode_aktif_kirim_ke_pelanggan_saat_diizinkan(): void
    {
        $tenant = $this->tenant('aktif');
        $incident = $this->incident($tenant);
        $customer = $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');

        $log = WhatsappMessageLog::first();
        $this->assertNotNull($log);
        $this->assertFalse($log->is_test);
        $this->assertSame(WhatsappPhone::normalize($customer->phone_number), $log->phone_number); // nomor pelanggan asli
        $this->assertSame(1, OutageCustomerNotification::where('decision', 'sent')->count());
    }

    // ── eksklusi ───────────────────────────────────────────────────────────

    public function test_eksklusi_status_optout_dan_pelanggan_dilindungi(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant);

        $down = $this->member($tenant, $incident, 'down');
        $this->member($tenant, $incident, 'selfcheck_manual');
        $this->member($tenant, $incident, 'down_stale');
        $this->member($tenant, $incident, 'suspect');
        $this->member($tenant, $incident, 'online');
        $this->member($tenant, $incident, 'down', ['auto_notify_opt_out' => true]);
        // Pelanggan dilindungi id=34.
        $protected = Customer::factory()->create(['id' => 34, 'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => CustomerStatus::Aktif, 'phone_number' => '081111111111']);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => 34, 'reseller_id' => null]);
        CustomerLinkState::create(['tenant_id' => $tenant->id, 'customer_id' => 34, 'subscription_id' => $sub->id, 'status' => 'down']);
        OutageIncidentCustomer::create(['incident_id' => $incident->id, 'customer_id' => 34, 'subscription_id' => $sub->id, 'down_at' => now()]);

        $this->notifier()->handle($incident, 'working');

        // Hanya 1 yang simulated (yang genuinely down + tidak dikecualikan).
        $this->assertSame(1, OutageCustomerNotification::where('decision', 'simulated')->count());
        $this->assertSame($down->id, OutageCustomerNotification::where('decision', 'simulated')->first()->customer_id);
        // opt-out & id 34 tercatat skipped; status non-down tercatat skipped.
        $this->assertTrue(OutageCustomerNotification::where('customer_id', 34)->where('decision', 'skipped')->exists());
    }

    // ── dedup ────────────────────────────────────────────────────────────

    public function test_dedup_tahap_sama_eta_sama(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');
        $this->notifier()->handle($incident, 'working'); // ulang

        $this->assertSame(1, OutageCustomerNotification::where('stage', 'started')->count());
    }

    // ── updated / resolved hanya ke penerima started ───────────────────────

    public function test_updated_dan_resolved_hanya_ke_penerima_started(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant);
        $a = $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working'); // started → a

        // Ganti ETA (perpanjang) → updated hanya ke a; tambah late joiner b.
        $incident->forceFill(['eta_at' => now()->addMinutes(60)])->save();
        $b = $this->member($tenant, $incident); // late joiner
        $this->notifier()->handle($incident, 'extended');

        $this->assertTrue(OutageCustomerNotification::where('customer_id', $a->id)->where('stage', 'updated')->exists());
        $this->assertFalse(OutageCustomerNotification::where('customer_id', $b->id)->where('stage', 'updated')->exists());
        // Late joiner b dapat started (bukan updated).
        $this->assertTrue(OutageCustomerNotification::where('customer_id', $b->id)->where('stage', 'started')->exists());

        // Resolved → hanya ke yang pernah started/updated (a & b).
        $incident->forceFill(['status' => OutageStatus::Resolved->value])->save();
        $this->notifier()->handle($incident, 'resolved');
        $this->assertSame(2, OutageCustomerNotification::where('stage', 'resolved')->count());
    }

    // ── batas per insiden ──────────────────────────────────────────────────

    public function test_batas_per_insiden(): void
    {
        $tenant = $this->tenant('uji', settingOverrides: ['customer_notify_max_per_incident' => 2]);
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);
        $this->member($tenant, $incident);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'working');

        $this->assertSame(2, OutageCustomerNotification::where('decision', 'simulated')->count());
        $this->assertSame(1, OutageCustomerNotification::where('decision', 'skipped')->where('reason', 'batas per insiden/jam')->count());
    }

    // ── trigger yang tidak relevan di v0.10.4 ──────────────────────────────

    // ── resolved insiden TEST tetap ke nomor uji walau held dibersihkan ────

    public function test_resolved_insiden_test_tetap_ke_nomor_uji_meski_held_dibersihkan(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant, held: true);
        $incident->forceFill(['scope_label' => 'TEST — uji'])->save();
        $this->member($tenant, $incident, status: 'online'); // TEST dianggap down

        $this->notifier()->handle($incident, 'working'); // started → nomor uji

        // Simulasikan outage:test-group-alert --resolve (held dibersihkan dulu).
        $incident->forceFill(['held' => false, 'status' => OutageStatus::Resolved->value])->save();
        $this->notifier()->handle($incident, 'resolved');

        $resolved = OutageCustomerNotification::where('incident_id', $incident->id)->where('stage', 'resolved')->get();
        $this->assertCount(1, $resolved);
        $this->assertSame('sent', $resolved->first()->decision);
        $this->assertTrue((bool) $resolved->first()->is_test);
        // Kedua tahap (started + resolved, event berbeda) terkirim ke nomor uji.
        $this->assertSame(2, WhatsappMessageLog::where('event_type', 'like', 'outage_customer_notice%')->where('is_test', true)->count());
    }

    // ── tiap tahap memakai event/template masing-masing ───────────────────

    public function test_tiap_tahap_pakai_event_masing_masing(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant, held: true, etaMinutes: 30);
        $incident->forceFill(['scope_label' => 'TEST — uji'])->save();
        $this->member($tenant, $incident, status: 'online');

        $this->notifier()->handle($incident, 'working');
        $incident->forceFill(['eta_at' => now()->addMinutes(60)])->save();
        $this->notifier()->handle($incident, 'extended');
        $incident->forceFill(['status' => OutageStatus::Resolved->value, 'held' => false])->save();
        $this->notifier()->handle($incident, 'resolved');

        $events = WhatsappMessageLog::where('event_type', 'like', 'outage_customer_notice%')->pluck('event_type')->map(fn ($e) => $e instanceof \BackedEnum ? $e->value : $e)->sort()->values()->all();
        $this->assertSame([
            'outage_customer_notice',
            'outage_customer_notice_resolved',
            'outage_customer_notice_updated',
        ], $events);
    }

    public function test_eta_beda_hari_dirender_dengan_penanda(): void
    {
        $tenant = $this->tenant('uji');
        // ETA besok 08:30 (sekarang di-set 03:00 WIB di setUp).
        $incident = $this->incident($tenant, held: true, etaMinutes: 0);
        $incident->forceFill(['scope_label' => 'TEST — uji', 'eta_at' => now()->addDay()->setTime(8, 30)])->save();
        $this->member($tenant, $incident, status: 'online');

        $this->notifier()->handle($incident, 'working');

        $log = WhatsappMessageLog::where('event_type', WhatsappEventType::OutageCustomerNotice->value)->first();
        $this->assertNotNull($log);
        $this->assertStringContainsString('besok', $log->rendered_content);
        $this->assertStringContainsString('08:30', $log->rendered_content);
    }

    public function test_trigger_no_work_tidak_mengirim(): void
    {
        $tenant = $this->tenant('uji');
        $incident = $this->incident($tenant);
        $this->member($tenant, $incident);

        $this->notifier()->handle($incident, 'no_work');
        $this->notifier()->handle($incident, 'no_answer');
        $this->notifier()->handle($incident, 'still_down');

        $this->assertSame(0, OutageCustomerNotification::count());
    }
}
