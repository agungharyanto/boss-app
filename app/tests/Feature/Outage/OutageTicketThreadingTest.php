<?php

namespace Tests\Feature\Outage;

use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageTicketDigest;
use App\Models\RegDistrict;
use App\Models\RegProvince;
use App\Models\RegRegency;
use App\Models\RegVillage;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappGroupRoute;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappNotificationGroup;
use App\Services\Network\Outage\CustomerRegionResolver;
use App\Services\Network\Outage\IncidentLocationService;
use App\Services\Network\Outage\OutageCustomerInquiryService;
use App\Services\Network\Outage\OutageCustomerNotifier;
use App\Services\Network\Outage\OutageGroupConversationService;
use App\Services\Network\Outage\OutageGroupMessenger;
use App\Services\Network\Outage\OutageTicketService;
use App\Services\Network\Outage\TicketAssigneeResolver;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupGatewayClient;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Services\Whatsapp\WhatsappSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * v0.10.7 — penugasan teknisi per kelurahan (K2), K3 (tolak non-tertugas),
 * K5 (minta kode), reply-threading, harvest id induk.
 */
class OutageTicketThreadingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private WhatsappNotificationGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->seedRegion();
        $this->group = WhatsappNotificationGroup::create([
            'tenant_id' => $this->tenant->id,
            'session_key' => 'direct',
            'jid' => '12345-67890@g.us',
            'label' => 'TEST Gangguan',
            'is_default' => true,
            'is_active' => true,
        ]);
        WhatsappGroupRoute::create([
            'tenant_id' => $this->tenant->id,
            'category' => 'outage_group_alert',
            'group_id' => $this->group->id,
        ]);
    }

    private function seedRegion(): void
    {
        RegProvince::insert([['code' => '33', 'name' => 'Jawa Tengah', 'name_normalized' => 'jawa tengah']]);
        RegRegency::insert([['code' => '33.01', 'province_code' => '33', 'name' => 'Kabupaten Cilacap', 'name_normalized' => 'kabupaten cilacap']]);
        RegDistrict::insert([['code' => '33.01.01', 'regency_code' => '33.01', 'name' => 'Kedungreja', 'name_normalized' => 'kedungreja']]);
        RegVillage::insert([
            ['code' => '33.01.01.2008', 'district_code' => '33.01.01', 'name' => 'Kaliwungu', 'name_normalized' => 'kaliwungu'],
            ['code' => '33.01.01.2002', 'district_code' => '33.01.01', 'name' => 'Bumireja', 'name_normalized' => 'bumireja'],
        ]);
    }

    private function technician(string $phone, ?string $villageCode = null): Technician
    {
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $tech = Technician::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'phone' => $phone, 'status' => 'active']);
        if ($villageCode !== null) {
            $tech->villages()->attach($villageCode);
        }

        return $tech;
    }

    private function incidentWithCustomer(string $code, ?string $villageCode): OutageIncident
    {
        $incident = OutageIncident::create([
            'tenant_id' => $this->tenant->id,
            'code' => $code,
            'scope_type' => 'customer',
            'scope_key' => $code,
            'status' => 'open',
            'verified' => true,
            'opened_at' => now(),
            'affected_count' => 1,
        ]);
        $customer = Customer::factory()->create(['tenant_id' => $this->tenant->id, 'install_village_code' => $villageCode]);
        $subscription = Subscription::factory()->create(['tenant_id' => $this->tenant->id, 'customer_id' => $customer->id]);
        OutageIncidentCustomer::create([
            'tenant_id' => $this->tenant->id,
            'incident_id' => $incident->id,
            'customer_id' => $customer->id,
            'subscription_id' => $subscription->id,
        ]);

        return $incident;
    }

    public function test_assignee_resolver_matches_village_technicians(): void
    {
        $match = $this->technician('6281000000001', '33.01.01.2008');
        $this->technician('6281000000002', '33.01.01.2002'); // desa lain
        $incident = $this->incidentWithCustomer('G0201', '33.01.01.2008');

        $assignees = app(TicketAssigneeResolver::class)->resolve($incident);
        $this->assertCount(1, $assignees);
        $this->assertSame($match->id, $assignees[0]['technician_id']);
    }

    public function test_assignee_resolver_falls_back_to_all_active_when_no_village(): void
    {
        $this->technician('6281000000001', '33.01.01.2008');
        $this->technician('6281000000002', '33.01.01.2002');
        $incident = $this->incidentWithCustomer('G0202', null); // pelanggan tanpa kode

        $assignees = app(TicketAssigneeResolver::class)->resolve($incident);
        $this->assertCount(2, $assignees); // semua teknisi aktif
    }

    private function ticketService(WhatsappGatewayService $gateway, ?WhatsappSessionService $sessions = null): OutageTicketService
    {
        if ($sessions === null) {
            $sessions = Mockery::mock(WhatsappSessionService::class);
            $sessions->shouldReceive('groupParticipants')->andReturn([])->byDefault();
        }

        return new OutageTicketService(
            new OutageGroupMessenger($gateway),
            new WhatsappGroupRouter,
            new IncidentLocationService,
            new TicketAssigneeResolver(new CustomerRegionResolver(new IncidentLocationService)),
            $sessions,
        );
    }

    private function handler(WhatsappGatewayService $gateway, OutageTicketService $ticket): OutageGroupConversationService
    {
        $client = Mockery::mock(WhatsappGroupGatewayClient::class);
        $client->shouldReceive('sendPoll')->andReturn('POLL')->byDefault();
        $notifier = Mockery::mock(OutageCustomerNotifier::class);
        $notifier->shouldReceive('handle')->andReturn(['sent' => 0, 'simulated' => 0, 'skipped' => 0])->byDefault();
        $inquiry = Mockery::mock(OutageCustomerInquiryService::class);
        $inquiry->shouldReceive('triggerMassSample')->andReturn(['sent' => 0, 'simulated' => 0, 'skipped' => 0])->byDefault();

        return new OutageGroupConversationService($gateway, $client, new WhatsappGroupRouter, new IncidentLocationService, $notifier, $inquiry, $ticket, new OutageGroupMessenger($gateway));
    }

    private function capturingGateway(array &$sent): WhatsappGatewayService
    {
        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')
            ->andReturnUsing(function ($event, $tenantId, $jid, $vars, $sessionKey = 'direct', $attachment = null, $reply = null) use (&$sent) {
                $sent[] = $vars['outage_message'] ?? '';

                // Kembalikan log nyata (seperti service asli) supaya
                // message_log_id/harvest bisa diuji.
                return WhatsappMessageLog::create([
                    'tenant_id' => $tenantId,
                    'phone_number' => $jid,
                    'event_type' => $event instanceof WhatsappEventType ? $event->value : $event,
                    'rendered_content' => $vars['outage_message'] ?? '',
                    'status' => 'queued',
                    'queued_at' => now(),
                ]);
            });

        return $gateway;
    }

    public function test_k3_ambil_rejected_for_non_assignee(): void
    {
        $assignee = $this->technician('6281111111111', '33.01.01.2008');
        $incident = $this->incidentWithCustomer('G0203', '33.01.01.2008');
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_assignees' => [['technician_id' => $assignee->id, 'user_id' => $assignee->user_id, 'phone' => '6281111111111', 'name' => $assignee->name]],
        ])->save();

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'G0203 AMBIL', [], [], ['phone' => '6289999999999', 'push_name' => 'Orang Lain'], null, null);

        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status, 'bukan tertugas → tetap OPEN');
        $this->assertNotEmpty($sent);
        $this->assertStringContainsString('ditugaskan ke', $sent[count($sent) - 1]);
    }

    public function test_k3_ambil_allowed_for_assignee(): void
    {
        $assignee = $this->technician('6281111111111', '33.01.01.2008');
        $incident = $this->incidentWithCustomer('G0204', '33.01.01.2008');
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_assignees' => [['technician_id' => $assignee->id, 'user_id' => $assignee->user_id, 'phone' => '6281111111111', 'name' => $assignee->name]],
        ])->save();

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'G0204 AMBIL', [], [], ['phone' => '6281111111111', 'push_name' => $assignee->name], null, null);

        $this->assertSame(OutageIncident::TICKET_IN_PROGRESS, $incident->refresh()->ticket_status);
    }

    public function test_customer_scope_ticket_message_does_not_double_name(): void
    {
        // Perbaikan Temuan E — scope Customer: label() SUDAH = nama pelanggan
        // (scope_label); jangan tulis lagi lewat $customerName (dulu dobel).
        $incident = OutageIncident::create([
            'tenant_id' => $this->tenant->id,
            'code' => 'G0301',
            'scope_type' => 'customer',
            'scope_key' => 'G0301',
            'scope_label' => 'Agung Haryanto',
            'status' => 'open',
            'verified' => true,
            'opened_at' => now(),
            'affected_count' => 1,
        ]);

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->ticketService($gateway)->open($incident, 'pelanggan lapor internet mati via bot WhatsApp', 'Agung Haryanto');

        $this->assertNotEmpty($sent);
        $this->assertSame(1, substr_count($sent[0], 'Agung Haryanto'), 'Nama pelanggan tidak boleh tampil dobel.');
        $this->assertStringContainsString('🎫 Tiket G0301 · Agung Haryanto', $sent[0]);
    }

    public function test_k5_no_code_no_reply_multiple_open_asks_for_code(): void
    {
        foreach (['G0205', 'G0206'] as $code) {
            $this->incidentWithCustomer($code, '33.01.01.2008')->forceFill([
                'ticket_status' => OutageIncident::TICKET_OPEN, 'ticket_opened_at' => now(),
            ])->save();
        }

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'ambil', [], [], ['phone' => '6281111111111'], null, null);

        $this->assertNotEmpty($sent);
        $this->assertStringContainsString('kode tiket', $sent[count($sent) - 1]);
    }

    public function test_reply_to_ticket_message_id_resolves_incident(): void
    {
        $assignee = $this->technician('6281111111111', '33.01.01.2008');
        $incident = $this->incidentWithCustomer('G0207', '33.01.01.2008');
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_message_id' => 'TICKET-MSG-1',
            'ticket_assignees' => [['technician_id' => $assignee->id, 'user_id' => $assignee->user_id, 'phone' => '6281111111111', 'name' => $assignee->name]],
        ])->save();

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        // Reply (quotedMessageId = TICKET-MSG-1) tanpa kode → resolve + AMBIL.
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'otw', [], [], ['phone' => '6281111111111'], null, 'TICKET-MSG-1');

        $this->assertSame(OutageIncident::TICKET_IN_PROGRESS, $incident->refresh()->ticket_status);
    }

    public function test_harvest_fills_ticket_message_id_from_sent_log(): void
    {
        $incident = $this->incidentWithCustomer('G0208', '33.01.01.2008');
        $log = WhatsappMessageLog::create([
            'tenant_id' => $this->tenant->id,
            'phone_number' => $this->group->jid,
            'event_type' => 'outage_group_alert',
            'rendered_content' => 'Tiket G0208 ...',
            'gateway_message_id' => 'GW-SENT-99',
            'status' => 'sent',
            'queued_at' => now(),
        ]);
        $incident->forceFill(['ticket_message_log_id' => $log->id])->save();

        app(OutageGroupMessenger::class)->harvestPendingParents($this->tenant->id);

        $this->assertSame('GW-SENT-99', $incident->refresh()->ticket_message_id);
    }

    // v0.10.9 — reply quoted yang TIDAK cocok ke insiden mana pun tidak boleh diam.

    public function test_v0109_unmatched_quote_with_one_open_ticket_applies_and_logs_event(): void
    {
        $assignee = $this->technician('6281111111111', '33.01.01.2008');
        $incident = $this->incidentWithCustomer('G0211', '33.01.01.2008');
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_message_id' => 'TICKET-MSG-REAL', // id tiket ASLI yang tersimpan
            'ticket_assignees' => [['technician_id' => $assignee->id, 'user_id' => $assignee->user_id, 'phone' => '6281111111111', 'name' => $assignee->name]],
        ])->save();

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        // Reply dengan quoted id yang TIDAK cocok (mis. ter-harvest gagal) +
        // tepat 1 tiket terbuka → diarahkan ke tiket itu + AMBIL oleh tertugas.
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'ambil', [], [], ['phone' => '6281111111111'], null, 'QUOTED-TAK-COCOK');

        $this->assertSame(OutageIncident::TICKET_IN_PROGRESS, $incident->refresh()->ticket_status);
        $this->assertTrue(
            OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'group_answer_unmatched_quote')->exists(),
            'event group_answer_unmatched_quote tercatat'
        );
    }

    public function test_v0109_unmatched_quote_with_multiple_open_tickets_asks_for_code(): void
    {
        foreach (['G0212', 'G0213'] as $code) {
            $this->incidentWithCustomer($code, '33.01.01.2008')->forceFill([
                'ticket_status' => OutageIncident::TICKET_OPEN, 'ticket_opened_at' => now(),
            ])->save();
        }

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'ambil', [], [], ['phone' => '6281111111111'], null, 'QUOTED-TAK-COCOK');

        $this->assertNotEmpty($sent);
        $this->assertStringContainsString('kode tiket', $sent[count($sent) - 1]);
    }

    public function test_v0109_unmatched_quote_with_no_open_ticket_replies_not_found(): void
    {
        // Insiden ada tapi TANPA tiket aktif → 0 tiket terbuka.
        $this->incidentWithCustomer('G0214', '33.01.01.2008');

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'ambil', [], [], ['phone' => '6281111111111'], null, 'QUOTED-TAK-COCOK');

        $this->assertNotEmpty($sent);
        $this->assertStringContainsString('Tidak ada tiket terbuka', $sent[count($sent) - 1]);
    }

    public function test_v0109_regular_chat_stays_silent_even_with_quote(): void
    {
        $this->incidentWithCustomer('G0215', '33.01.01.2008')->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN, 'ticket_opened_at' => now(),
        ])->save();

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        // Obrolan biasa (bukan kata perintah), meski me-reply → tetap diabaikan.
        $this->handler($gateway, $this->ticketService($gateway))
            ->handleGroupAnswer($this->group, 'terima kasih infonya', [], [], ['phone' => '6281111111111'], null, 'QUOTED-APAPUN');

        $this->assertEmpty($sent, 'obrolan biasa → tidak ada balasan');
    }

    public function test_digest_sent_once_for_held_tickets(): void
    {
        $digest = OutageTicketDigest::create(['tenant_id' => $this->tenant->id]);
        foreach (['G0209', 'G0210'] as $code) {
            $this->incidentWithCustomer($code, '33.01.01.2008')->forceFill([
                'ticket_status' => OutageIncident::TICKET_OPEN, 'ticket_opened_at' => now(), 'ticket_digest_id' => $digest->id,
            ])->save();
        }

        $sent = [];
        $gateway = $this->capturingGateway($sent);
        $this->ticketService($gateway)->sendPendingDigest($this->tenant->id, $this->group);

        $this->assertCount(1, $sent, 'satu pesan ringkasan');
        $this->assertStringContainsString('2 tiket', $sent[0]);
        $this->assertNotNull($digest->refresh()->message_log_id);
    }
}
