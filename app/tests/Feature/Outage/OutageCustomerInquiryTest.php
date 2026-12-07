<?php

namespace Tests\Feature\Outage;

use App\Enums\CustomerStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Enums\WhatsappSessionStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerConversation;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\WhatsappMessageTemplate;
use App\Models\WhatsappSession;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Network\Outage\OutageCustomerInquiryService;
use App\Support\WhatsappPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * v0.10.5 — OutageCustomerInquiryService: pemicu individual (debounce), sampel
 * massal, eksklusi/cooldown, mode uji (simulated), insiden TEST (ke nomor uji,
 * maks 1), dan power_outage (lihat OutageCustomerConversationTest untuk ambang).
 */
class OutageCustomerInquiryTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_NUMBER = '087800004939';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 10, 0, 0, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): OutageCustomerInquiryService
    {
        return app(OutageCustomerInquiryService::class);
    }

    private function tenant(string $mode): Tenant
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['customer_notify_mode' => $mode]);
        WorkOrderDispatchSettings::forTenant($tenant->id)->update([
            'customer_auto_notify_enabled' => true,
            'invoice_pdf_test_mode_enabled' => false,
            'invoice_pdf_test_recipient' => self::TEST_NUMBER,
        ]);
        WhatsappSession::factory()->create([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => WhatsappSessionStatus::Connected,
        ]);
        foreach ([
            WhatsappEventType::OutageCustomerInquiry->value => 'Internet putus sejak {down_at}. {customer_name} 1/2/3/4 — {company_name} CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryAck->value => '{customer_name}: {jawaban}. {tindak_lanjut} — {company_name} CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryFollowup->value => '{customer_name} modem nyala? 1/2 — {company_name}',
            WhatsappEventType::OutageCustomerInquiryClosed->value => '{customer_name} normal. — {company_name} CS {cs_number}',
        ] as $event => $content) {
            WhatsappMessageTemplate::create([
                'tenant_id' => $tenant->id, 'reseller_id' => null,
                'event_type' => $event, 'content' => $content, 'is_active' => true,
            ]);
        }

        return $tenant;
    }

    private function customerIncident(Tenant $tenant, string $status, int $downMinutesAgo, bool $held = false, array $custOverrides = []): array
    {
        $customer = Customer::factory()->create(array_merge([
            'tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => CustomerStatus::Aktif,
            'phone_number' => '08'.random_int(1000000000, 1999999999),
        ], $custOverrides));
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'reseller_id' => null]);
        CustomerLinkState::create([
            'tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'status' => $status, 'down_detected_at' => now()->subMinutes($downMinutesAgo),
        ]);
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'code' => 'G'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'scope_type' => OutageScopeType::Customer->value,
            'scope_key' => (string) $sub->id,
            'scope_label' => $held ? 'TEST — Uji Pertanyaan Pelanggan' : $customer->name,
            'status' => OutageStatus::Open->value,
            'verified' => true, 'held' => $held, 'affected_count' => 1, 'opened_at' => now()->subMinutes($downMinutesAgo),
        ]);
        OutageIncidentCustomer::create([
            'incident_id' => $incident->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id,
            'down_at' => now()->subMinutes($downMinutesAgo),
        ]);

        return [$customer, $incident, $sub];
    }

    // ── pemicu individual ──────────────────────────────────────────────────

    public function test_individual_down_lewat_debounce_dikirim_aktif(): void
    {
        $tenant = $this->tenant('aktif');
        [$customer] = $this->customerIncident($tenant, 'down', 20);

        $stats = $this->service()->triggerIndividualDue($tenant->id);

        $this->assertSame(1, $stats['sent']);
        $this->assertDatabaseHas('outage_customer_conversations', [
            'customer_id' => $customer->id, 'state' => 'asked', 'is_test' => false,
            'recipient_phone' => WhatsappPhone::normalize($customer->phone_number),
        ]);
        $this->assertDatabaseHas('whatsapp_message_logs', [
            'event_type' => WhatsappEventType::OutageCustomerInquiry->value,
            'phone_number' => WhatsappPhone::normalize($customer->phone_number),
            'is_test' => false,
        ]);
    }

    public function test_individual_belum_lewat_debounce_tidak_dikirim(): void
    {
        $tenant = $this->tenant('aktif');
        $this->customerIncident($tenant, 'down', 5); // < 15 menit

        $stats = $this->service()->triggerIndividualDue($tenant->id);

        $this->assertSame(0, $stats['sent'] + $stats['simulated']);
        $this->assertDatabaseCount('outage_customer_conversations', 0);
    }

    public function test_mode_uji_insiden_nyata_disimulasikan_tanpa_kirim_tanpa_percakapan(): void
    {
        $tenant = $this->tenant('uji');
        $this->customerIncident($tenant, 'down', 20);

        $stats = $this->service()->triggerIndividualDue($tenant->id);

        $this->assertSame(1, $stats['simulated']);
        $this->assertSame(0, $stats['sent']);
        $this->assertDatabaseCount('outage_customer_conversations', 0);
        $this->assertDatabaseHas('outage_customer_notifications', ['stage' => 'inquiry', 'decision' => 'simulated']);
        $this->assertDatabaseCount('whatsapp_message_logs', 0);
    }

    public function test_simulasi_tidak_berulang_antar_tick(): void
    {
        $tenant = $this->tenant('uji');
        $this->customerIncident($tenant, 'down', 20);

        $this->service()->triggerIndividualDue($tenant->id);
        $this->service()->triggerIndividualDue($tenant->id); // tick ke-2

        $this->assertDatabaseCount('outage_customer_notifications', 1); // bukan 2
    }

    public function test_insiden_test_dikirim_ke_nomor_uji(): void
    {
        $tenant = $this->tenant('uji'); // mode uji, TAPI insiden TEST tetap dikirim
        [$customer, $incident] = $this->customerIncident($tenant, 'down', 20, held: true);

        $stats = $this->service()->triggerForIncident($incident);

        $this->assertSame(1, $stats['sent']);
        $this->assertDatabaseHas('whatsapp_message_logs', [
            'event_type' => WhatsappEventType::OutageCustomerInquiry->value,
            'phone_number' => WhatsappPhone::normalize(self::TEST_NUMBER),
            'is_test' => true,
        ]);
        $this->assertDatabaseHas('outage_customer_conversations', [
            'incident_id' => $incident->id, 'is_test' => true,
            'recipient_phone' => WhatsappPhone::normalize(self::TEST_NUMBER),
        ]);
    }

    public function test_insiden_test_maks_satu_pertanyaan_per_insiden(): void
    {
        $tenant = $this->tenant('uji');
        [, $incident] = $this->customerIncident($tenant, 'down', 20, held: true);
        // dua anggota, tapi batas TEST = 1.
        $cust2 = Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => null, 'phone_number' => '08'.random_int(1000000000, 1999999999)]);
        $sub2 = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $cust2->id, 'reseller_id' => null]);
        OutageIncidentCustomer::create(['incident_id' => $incident->id, 'customer_id' => $cust2->id, 'subscription_id' => $sub2->id, 'down_at' => now()]);

        $stats = $this->service()->triggerForIncident($incident);

        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, OutageCustomerConversation::where('incident_id', $incident->id)->count());
    }

    public function test_eksklusi_pelanggan_dilindungi_dan_optout(): void
    {
        $tenant = $this->tenant('aktif');
        [, $incidentProtected] = $this->customerIncident($tenant, 'down', 20, custOverrides: ['id' => 571]);
        $this->service()->triggerForIncident($incidentProtected);
        $this->assertDatabaseHas('outage_customer_notifications', ['incident_id' => $incidentProtected->id, 'decision' => 'skipped']);

        [, $incidentOptOut] = $this->customerIncident($tenant, 'down', 20, custOverrides: ['auto_notify_opt_out' => true]);
        $this->service()->triggerForIncident($incidentOptOut);
        $this->assertDatabaseCount('whatsapp_message_logs', 0);
    }

    public function test_status_bukan_down_tidak_ditanya(): void
    {
        $tenant = $this->tenant('aktif');
        [, $incident] = $this->customerIncident($tenant, 'selfcheck_manual', 20);

        $stats = $this->service()->triggerForIncident($incident);

        $this->assertSame(0, $stats['sent']);
        $this->assertDatabaseHas('outage_customer_notifications', ['decision' => 'skipped', 'reason' => 'tidak terpantau down / sudah pulih']);
    }

    public function test_cooldown_24_jam_tidak_tanya_ulang(): void
    {
        $tenant = $this->tenant('aktif');
        [$customer, $incident, $sub] = $this->customerIncident($tenant, 'down', 20);

        // Percakapan lama (5 jam lalu) untuk pelanggan yang sama di insiden lain.
        OutageCustomerConversation::create([
            'tenant_id' => $tenant->id, 'incident_id' => $incident->id + 999, 'customer_id' => $customer->id,
            'recipient_phone' => WhatsappPhone::normalize($customer->phone_number), 'state' => 'closed',
            'asked_at' => now()->subHours(5),
        ]);

        $stats = $this->service()->triggerForIncident($incident);

        $this->assertSame(0, $stats['sent']);
        $this->assertDatabaseHas('outage_customer_notifications', ['decision' => 'skipped', 'reason' => 'sudah ditanya dalam 24 jam']);
    }

    public function test_sampel_massal_dibatasi_ukuran(): void
    {
        $tenant = $this->tenant('aktif');
        OutageSetting::forTenant($tenant->id)->update(['mass_inquiry_sample_size' => 2]);

        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id, 'code' => 'G9001', 'scope_type' => OutageScopeType::Vlan->value,
            'scope_key' => '10', 'scope_label' => 'VLAN 10', 'status' => OutageStatus::Open->value,
            'verified' => true, 'held' => false, 'affected_count' => 4, 'opened_at' => now(),
        ]);
        for ($i = 0; $i < 4; $i++) {
            $c = Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => null, 'phone_number' => '08'.random_int(1000000000, 1999999999)]);
            $s = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $c->id, 'reseller_id' => null]);
            CustomerLinkState::create(['tenant_id' => $tenant->id, 'customer_id' => $c->id, 'subscription_id' => $s->id, 'status' => 'down']);
            OutageIncidentCustomer::create(['incident_id' => $incident->id, 'customer_id' => $c->id, 'subscription_id' => $s->id, 'down_at' => now()]);
        }

        $stats = $this->service()->triggerMassSample($incident);

        $this->assertSame(2, $stats['sent']);
        $this->assertSame(2, OutageCustomerConversation::where('incident_id', $incident->id)->count());
    }

    public function test_power_outage_menghentikan_pertanyaan_sampel(): void
    {
        $tenant = $this->tenant('aktif');
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id, 'code' => 'G9002', 'scope_type' => OutageScopeType::Vlan->value,
            'scope_key' => '10', 'scope_label' => 'VLAN 10', 'status' => OutageStatus::Open->value,
            'verified' => true, 'held' => false, 'affected_count' => 2, 'opened_at' => now(), 'cause' => 'power_outage',
        ]);
        $c = Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => null, 'phone_number' => '0812'.random_int(1000000, 9999999)]);
        $s = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $c->id, 'reseller_id' => null]);
        CustomerLinkState::create(['tenant_id' => $tenant->id, 'customer_id' => $c->id, 'subscription_id' => $s->id, 'status' => 'down']);
        OutageIncidentCustomer::create(['incident_id' => $incident->id, 'customer_id' => $c->id, 'subscription_id' => $s->id, 'down_at' => now()]);

        $stats = $this->service()->triggerMassSample($incident);

        $this->assertSame(0, $stats['sent']);
    }
}
