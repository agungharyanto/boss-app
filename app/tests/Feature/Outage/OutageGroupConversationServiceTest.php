<?php

namespace Tests\Feature\Outage;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Technician;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappGroupRoute;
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

class OutageGroupConversationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private WhatsappNotificationGroup $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->group = WhatsappNotificationGroup::create([
            'tenant_id' => $this->tenant->id,
            'session_key' => 'direct',
            'jid' => '120363000000000001@g.us',
            'label' => 'TEST Gangguan',
            'is_default' => true,
            'is_active' => true,
        ]);
        WhatsappGroupRoute::create([
            'tenant_id' => $this->tenant->id,
            'category' => WhatsappEventType::OutageGroupAlert->value,
            'group_id' => $this->group->id,
        ]);
        OutageSetting::forTenant($this->tenant->id)->update([
            'group_alert_enabled' => true,
            'group_alert_baseline_at' => now()->subMinute(),
        ]);
    }

    private function makeService(?string $pollReturn = 'POLL-1', ?WhatsappGroupGatewayClient &$clientMock = null): OutageGroupConversationService
    {
        $clientMock = Mockery::mock(WhatsappGroupGatewayClient::class);
        $clientMock->shouldReceive('sendPoll')->andReturn($pollReturn)->byDefault();

        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')->andReturnNull()->byDefault();

        return new OutageGroupConversationService($gateway, $clientMock, new WhatsappGroupRouter, new IncidentLocationService, $this->notifierMock(), $this->inquiryMock(), $this->ticketMock(), new OutageGroupMessenger($gateway));
    }

    /**
     * Notifier pelanggan v0.10.4 di-mock no-op di test ini (fokusnya percakapan
     * GRUP; notif pelanggan diuji terpisah di OutageCustomerNotifierTest).
     */
    private function notifierMock(): OutageCustomerNotifier
    {
        $m = Mockery::mock(OutageCustomerNotifier::class);
        $m->shouldReceive('handle')->andReturn(['sent' => 0, 'simulated' => 0, 'skipped' => 0])->byDefault();

        return $m;
    }

    /** v0.10.5 — pertanyaan pelanggan + tiket di-mock no-op di test GRUP. */
    private function inquiryMock(): OutageCustomerInquiryService
    {
        $m = Mockery::mock(OutageCustomerInquiryService::class);
        $m->shouldReceive('triggerMassSample')->andReturn(['sent' => 0, 'simulated' => 0, 'skipped' => 0])->byDefault();

        return $m;
    }

    private function ticketMock(): OutageTicketService
    {
        $m = Mockery::mock(OutageTicketService::class);
        $m->shouldReceive('hasActiveTicket')->andReturn(false)->byDefault();
        $m->shouldReceive('assign')->byDefault();
        $m->shouldReceive('markDone')->byDefault();
        $m->shouldReceive('open')->byDefault();
        $m->shouldReceive('reopen')->byDefault();
        // v0.10.7 — dipanggil tiap tick + jalur K3.
        $m->shouldReceive('sendPendingDigest')->byDefault();
        $m->shouldReceive('replyGroup')->byDefault();
        $m->shouldReceive('isAssignee')->andReturn(true)->byDefault();
        $m->shouldReceive('assigneeLabel')->andReturn('teknisi')->byDefault();

        return $m;
    }

    /** v0.10.7 — OutageTicketService NYATA (ctor baru) untuk uji alur tiket. */
    private function ticketService(WhatsappGatewayService $gateway): OutageTicketService
    {
        return new OutageTicketService(
            new OutageGroupMessenger($gateway),
            new WhatsappGroupRouter,
            new IncidentLocationService,
            new TicketAssigneeResolver(new CustomerRegionResolver(new IncidentLocationService)),
            Mockery::mock(WhatsappSessionService::class),
        );
    }

    /**
     * Service dengan gateway yang MENANGKAP teks pesan grup ke $sent, supaya
     * isi balasan ("Diterima" vs "Jawaban diubah") bisa diperiksa.
     *
     * @param  list<string>  $sent
     */
    private function makeServiceCapturing(array &$sent): OutageGroupConversationService
    {
        $client = Mockery::mock(WhatsappGroupGatewayClient::class);
        $client->shouldReceive('sendPoll')->andReturn('POLL-1')->byDefault();

        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')
            ->andReturnUsing(function ($event, $tenantId, $jid, $vars, $sessionKey = 'direct') use (&$sent) {
                $sent[] = $vars['outage_message'] ?? '';

                return null;
            });

        return new OutageGroupConversationService($gateway, $client, new WhatsappGroupRouter, new IncidentLocationService, $this->notifierMock(), $this->inquiryMock(), $this->ticketMock(), new OutageGroupMessenger($gateway));
    }

    private function incident(array $attrs = []): OutageIncident
    {
        return OutageIncident::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'code' => 'G0001',
            'scope_type' => OutageScopeType::Nas->value,
            'scope_key' => '172.23.195.2',
            'scope_label' => 'NAS gateway 172.23.195.2',
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'affected_count' => 10,
            'opened_at' => now(),
            'group_state' => OutageGroupState::None->value,
        ], $attrs));
    }

    // ---- parser (murni) ----

    public function test_parse_answer_teks(): void
    {
        $this->assertSame(['action' => 'YA', 'eta' => 60, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 YA 60'));
        $this->assertSame(['action' => 'YA', 'eta' => 60, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 YA 1j'));
        $this->assertSame(['action' => 'YA', 'eta' => 120, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 YA 2 jam'));
        $this->assertSame(['action' => 'TIDAK', 'eta' => null, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 TIDAK'));
        $this->assertSame(['action' => 'SELESAI', 'eta' => null, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 SELESAI'));
        $this->assertSame(['action' => 'BELUM', 'eta' => 30, 'code' => 'G0123'], OutageGroupConversationService::parseAnswer('G0123 BELUM 30'));
        // Reply tanpa kode (dicocokkan lewat quoted_message_id).
        $this->assertSame(['action' => 'YA', 'eta' => 90, 'code' => null], OutageGroupConversationService::parseAnswer('YA 90'));
        $this->assertNull(OutageGroupConversationService::parseAnswer('halo apa kabar'));
    }

    public function test_parse_eta(): void
    {
        $this->assertSame(60, OutageGroupConversationService::parseEtaMinutes('60'));
        $this->assertSame(60, OutageGroupConversationService::parseEtaMinutes('1j'));
        $this->assertSame(120, OutageGroupConversationService::parseEtaMinutes('2 jam'));
        $this->assertSame(90, OutageGroupConversationService::parseEtaMinutes('90'));
        $this->assertNull(OutageGroupConversationService::parseEtaMinutes('tanpa angka'));
    }

    // ---- tick: alert ----

    public function test_alert_dikirim_sekali_per_insiden(): void
    {
        $incident = $this->incident();
        $service = $this->makeService('POLL-1', $client);
        $client->shouldReceive('sendPoll')->once()->andReturn('POLL-1');

        $service->tick($this->tenant->id);
        $service->tick($this->tenant->id); // kedua kali: state Asked, tidak alert lagi

        $incident->refresh();
        $this->assertSame(OutageGroupState::Asked, $incident->group_state);
        $this->assertSame('POLL-1', $incident->group_poll_id);
        $this->assertSame('POLL-1', $incident->group_message_id);
    }

    public function test_insiden_sebelum_baseline_tidak_dialert(): void
    {
        OutageSetting::forTenant($this->tenant->id)->update(['group_alert_baseline_at' => now()]);
        $incident = $this->incident(['opened_at' => now()->subHour()]);

        $service = $this->makeService('POLL-1', $client);
        $client->shouldReceive('sendPoll')->never();

        $service->tick($this->tenant->id);

        $this->assertSame(OutageGroupState::None, $incident->fresh()->group_state);
    }

    public function test_tanpa_route_tidak_kirim(): void
    {
        WhatsappGroupRoute::where('tenant_id', $this->tenant->id)->delete();
        $this->incident();

        $service = $this->makeService('POLL-1', $client);
        $client->shouldReceive('sendPoll')->never();

        $res = $service->tick($this->tenant->id);

        $this->assertTrue($res['skipped_no_route']);
    }

    public function test_timeout_10_menit_jadi_no_answer(): void
    {
        $incident = $this->incident([
            'group_state' => OutageGroupState::Asked->value,
            'group_asked_at' => now()->subMinutes(11),
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
        ]);

        $this->makeService()->tick($this->tenant->id);

        $incident->refresh();
        $this->assertSame(OutageGroupState::NoAnswer, $incident->group_state);
        $this->assertSame('no_technician_work', $incident->cause);
    }

    public function test_insiden_held_tidak_timeout_jadi_no_answer(): void
    {
        $incident = $this->incident([
            'group_state' => OutageGroupState::Asked->value,
            'group_asked_at' => now()->subMinutes(30),
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
            'held' => true,
        ]);

        $this->makeService()->tick($this->tenant->id);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Asked, $incident->group_state); // tetap menunggu jawaban
    }

    public function test_t5_pre_eta_kirim_poll_sudah_selesai(): void
    {
        $incident = $this->incident([
            'group_state' => OutageGroupState::Working->value,
            'eta_at' => now()->addMinutes(3),
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
            'reminder_sent_at' => null,
        ]);

        $service = $this->makeService('POLL-2', $client);
        $client->shouldReceive('sendPoll')->once()->andReturn('POLL-2');

        $service->tick($this->tenant->id);

        $incident->refresh();
        $this->assertSame(OutageGroupState::AwaitingDone, $incident->group_state);
        $this->assertSame('POLL-2', $incident->group_poll_id);
        $this->assertNotNull($incident->reminder_sent_at);
    }

    public function test_selesai_lalu_masih_down_kirim_peringatan(): void
    {
        $incident = $this->incident([
            'group_state' => OutageGroupState::DoneReported->value,
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
            'reminder_sent_at' => now()->subMinutes(11),
        ]);
        $cust = Customer::factory()->create(['tenant_id' => $this->tenant->id]);
        $sub = Subscription::factory()->create(['customer_id' => $cust->id, 'tenant_id' => $this->tenant->id, 'status' => SubscriptionStatus::Active]);
        OutageIncidentCustomer::create([
            'incident_id' => $incident->id,
            'customer_id' => $cust->id,
            'subscription_id' => $sub->id,
            'down_at' => now()->subHour(),
        ]);

        $service = $this->makeService('POLL-3', $client);
        $client->shouldReceive('sendPoll')->once()->andReturn('POLL-3');

        $service->tick($this->tenant->id);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertSame('POLL-3', $incident->group_poll_id);
    }

    public function test_resolved_kirim_pulih_dan_abaikan_vote_berikutnya(): void
    {
        $incident = $this->incident([
            'status' => OutageStatus::Resolved->value,
            'resolved_at' => now(),
            'group_state' => OutageGroupState::Working->value,
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
            'eta_at' => now()->addMinutes(30),
        ]);

        $service = $this->makeService();
        $service->tick($this->tenant->id);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Resolved, $incident->group_state);

        // Vote setelah ditutup → diabaikan (state tidak berubah, ada event ignored).
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_60], [], ['phone' => '081234567890'], 'POLL-1', null);

        $this->assertSame(OutageGroupState::Resolved, $incident->fresh()->group_state);
        $this->assertTrue(OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'group_answer_ignored')->exists());
    }

    public function test_batas_pesan_per_insiden_memblokir_kirim(): void
    {
        OutageSetting::forTenant($this->tenant->id)->update(['group_max_messages_per_incident' => 0]);
        $this->incident();

        $service = $this->makeService('POLL-1', $client);
        $client->shouldReceive('sendPoll')->never();

        $service->tick($this->tenant->id);
    }

    public function test_batas_pesan_per_jam_memblokir_kirim(): void
    {
        OutageSetting::forTenant($this->tenant->id)->update(['group_max_messages_per_hour' => 1]);
        $incident = $this->incident();
        // Satu pesan grup sudah terkirim jam ini untuk tenant.
        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'group_sent',
            'body' => 'x',
        ]);

        $service = $this->makeService('POLL-1', $client);
        $client->shouldReceive('sendPoll')->never();

        $service->tick($this->tenant->id);
    }

    // ---- handleGroupAnswer ----

    public function test_poll_ya_1_jam_set_eta_dan_working(): void
    {
        $incident = $this->incident([
            'group_state' => OutageGroupState::Asked->value,
            'group_poll_id' => 'POLL-1',
            'group_message_id' => 'POLL-1',
            'group_asked_at' => now(),
        ]);
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        Technician::create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'name' => 'Firman', 'phone' => '081234567890', 'status' => 'active']);

        $service = $this->makeService();
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_60], [], ['phone' => '081234567890', 'is_lid' => false, 'push_name' => 'Firman HP'], 'POLL-1', null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertSame('technician_work', $incident->cause);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes($incident->eta_at, false), 1);
        $this->assertSame('Firman', $incident->group_answered_by['technician_name'] ?? null);
    }

    public function test_teks_ya_dengan_eta_variatif(): void
    {
        foreach ([['G0001 YA 60', 60], ['G0001 YA 1j', 60], ['G0001 YA 2 jam', 120]] as [$cmd, $expected]) {
            $incident = $this->incident(['code' => 'G0001', 'group_state' => OutageGroupState::Asked->value, 'group_asked_at' => now()]);

            $this->makeService()->handleGroupAnswer($this->group, $cmd, [], [], ['phone' => '081234567890'], null, null);

            $incident->refresh();
            $this->assertSame(OutageGroupState::Working, $incident->group_state, $cmd);
            $this->assertEqualsWithDelta($expected, now()->diffInMinutes($incident->eta_at, false), 1, $cmd);

            $incident->delete();
        }
    }

    public function test_reply_ke_group_message_id_tanpa_kode(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_message_id' => 'POLL-1', 'group_asked_at' => now()]);

        $this->makeService()->handleGroupAnswer($this->group, 'YA 90', [], [], ['phone' => '081234567890'], null, 'POLL-1');

        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertEqualsWithDelta(90, now()->diffInMinutes($incident->eta_at, false), 1);
    }

    public function test_tidak_jadi_no_answer(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $this->makeService()->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_TIDAK], [], ['phone' => '081234567890'], 'POLL-1', null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::NoAnswer, $incident->group_state);
        $this->assertSame('no_technician_work', $incident->cause);
    }

    public function test_poll_vote_via_hash_fallback_diproses(): void
    {
        // Gateway tak bisa memetakan hash→nama → Laravel memetakan sendiri
        // (hash SHA-256 label opsi). Vote "Tidak ada pekerjaan" via hash.
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $hash = hash('sha256', OutageGroupConversationService::OPT_TIDAK);

        $this->makeService()->handleGroupAnswer($this->group, null, [], [$hash], ['phone' => '081234567890', 'push_name' => 'Agung'], 'POLL-1', null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::NoAnswer, $incident->group_state);
        $this->assertSame('no_technician_work', $incident->cause);
    }

    public function test_belum_memperpanjang_eta(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::AwaitingDone->value, 'group_poll_id' => 'POLL-2', 'eta_at' => now()->addMinutes(2)]);

        $this->makeService()->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_BELUM_30], [], ['phone' => '081234567890'], 'POLL-2', null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($incident->eta_at, false), 1);
    }

    public function test_selesai_jadi_done_reported(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Working->value, 'group_poll_id' => 'POLL-1', 'eta_at' => now()->addMinutes(10)]);

        $this->makeService()->handleGroupAnswer($this->group, 'G0001 SELESAI', [], [], ['phone' => '081234567890'], null, null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::DoneReported, $incident->group_state);
        $this->assertNotNull($incident->reminder_sent_at);
    }

    // ---- v0.10.3 ganti pilihan ----

    private array $voter = ['phone' => '081234567890', 'is_lid' => false, 'push_name' => 'Agung Haryanto'];

    public function test_ya_lalu_tidak_konfirmasi_lalu_jawaban_diubah_dan_eta_dibatalkan(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $sent = [];
        $service = $this->makeServiceCapturing($sent);

        // Vote pertama: YA ~30 menit → konfirmasi "Diterima", ETA terset.
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_30], [], $this->voter, 'POLL-1', null);
        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertNotNull($incident->eta_at);
        $this->assertSame('technician_work', $incident->cause);

        // Vote kedua (ganti) oleh pemilih yang SAMA: TIDAK → "Jawaban diubah",
        // eta_at dibatalkan, cause no_technician_work.
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_TIDAK], [], $this->voter, 'POLL-1', null);
        $incident->refresh();
        $this->assertSame(OutageGroupState::NoAnswer, $incident->group_state);
        $this->assertNull($incident->eta_at);
        $this->assertSame('no_technician_work', $incident->cause);

        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Diterima', $sent[0]);
        $this->assertStringContainsString('Jawaban diubah oleh Agung Haryanto', $sent[1]);
        $this->assertStringNotContainsString('Diterima', $sent[1]);
    }

    public function test_tidak_lalu_ya_set_eta_baru(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $sent = [];
        $service = $this->makeServiceCapturing($sent);

        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_TIDAK], [], $this->voter, 'POLL-1', null);
        $incident->refresh();
        $this->assertSame(OutageGroupState::NoAnswer, $incident->group_state);

        // TIDAK → YA 60 (pemilih sama) diterima walau state NoAnswer, set ETA baru.
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_60], [], $this->voter, 'POLL-1', null);
        $incident->refresh();
        $this->assertSame(OutageGroupState::Working, $incident->group_state);
        $this->assertSame('technician_work', $incident->cause);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes($incident->eta_at, false), 1);

        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Jawaban diubah oleh Agung Haryanto', $sent[1]);
    }

    public function test_vote_sama_diulang_tanpa_balasan(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $sent = [];
        $service = $this->makeServiceCapturing($sent);

        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_60], [], $this->voter, 'POLL-1', null);
        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_60], [], $this->voter, 'POLL-1', null);

        // Hanya SATU balasan (vote kedua identik → diabaikan).
        $this->assertCount(1, $sent);
        $this->assertTrue(OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'group_answer_repeat')->exists());
    }

    public function test_vote_kosong_diabaikan_dan_dicatat(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $sent = [];
        $service = $this->makeServiceCapturing($sent);

        // Vote dikosongkan: teks null, tanpa opsi & hash, tapi mereferensikan poll.
        $service->handleGroupAnswer($this->group, null, [], [], $this->voter, 'POLL-1', null);

        $incident->refresh();
        $this->assertSame(OutageGroupState::Asked, $incident->group_state); // tidak berubah
        $this->assertCount(0, $sent); // tanpa balasan
        $this->assertTrue(OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'group_answer_empty')->exists());
    }

    public function test_satu_vote_tidak_pernah_menghasilkan_dua_jawaban(): void
    {
        $incident = $this->incident(['group_state' => OutageGroupState::Asked->value, 'group_poll_id' => 'POLL-1', 'group_asked_at' => now()]);

        $sent = [];
        $service = $this->makeServiceCapturing($sent);

        $service->handleGroupAnswer($this->group, null, [OutageGroupConversationService::OPT_YA_30], [], $this->voter, 'POLL-1', null);

        $this->assertCount(1, $sent);
        $this->assertSame(1, OutageIncidentEvent::where('incident_id', $incident->id)->where('kind', 'group_answer_ya')->count());
    }

    // ── v0.10.5 tiket grup (AMBIL / SELESAI) ─────────────────────────────

    private function serviceRealTicket(): OutageGroupConversationService
    {
        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')->andReturnNull()->byDefault();
        $client = Mockery::mock(WhatsappGroupGatewayClient::class);
        $client->shouldReceive('sendPoll')->andReturn('POLL-1')->byDefault();
        $ticket = $this->ticketService($gateway);

        return new OutageGroupConversationService($gateway, $client, new WhatsappGroupRouter, new IncidentLocationService, $this->notifierMock(), $this->inquiryMock(), $ticket, new OutageGroupMessenger($gateway));
    }

    public function test_ambil_lalu_selesai_menggerakkan_tiket(): void
    {
        // v0.10.7 (K3) — teknisi tertugas: Technician + ter-assign ke tiket.
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $tech = Technician::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'phone' => '6281234567890', 'status' => 'active']);

        $incident = $this->incident([
            'code' => 'G0101',
            'scope_type' => OutageScopeType::Customer->value,
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_assignees' => [['technician_id' => $tech->id, 'user_id' => $user->id, 'phone' => '6281234567890', 'name' => $tech->name]],
        ]);

        $service = $this->serviceRealTicket();

        $service->handleGroupAnswer($this->group, 'G0101 AMBIL', [], [], ['phone' => '081234567890', 'push_name' => 'Teknisi A'], null, null);
        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_IN_PROGRESS, $incident->ticket_status);
        $this->assertSame($tech->name, $incident->ticket_assigned_label);

        $service->handleGroupAnswer($this->group, 'G0101 SELESAI', [], [], ['phone' => '081234567890', 'push_name' => 'Teknisi A'], null, null);
        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_DONE, $incident->ticket_status);
        $this->assertNotNull($incident->ticket_closed_at);
    }

    public function test_ambil_tanpa_tiket_diabaikan(): void
    {
        $incident = $this->incident(['code' => 'G0102', 'group_state' => OutageGroupState::Asked->value]);

        $this->serviceRealTicket()->handleGroupAnswer($this->group, 'G0102 AMBIL', [], [], ['phone' => '081234567890'], null, null);

        $incident->refresh();
        $this->assertNull($incident->ticket_status);
    }

    // Service capturing + ticket service NYATA (untuk hitung pesan grup SELESAI).
    private function serviceCapturingRealTicket(array &$sent): OutageGroupConversationService
    {
        $gateway = Mockery::mock(WhatsappGatewayService::class);
        $gateway->shouldReceive('buildAndQueueForGroup')
            ->andReturnUsing(function ($event, $tenantId, $jid, $vars, $sessionKey = 'direct') use (&$sent) {
                $sent[] = $vars['outage_message'] ?? '';

                return null;
            });
        $client = Mockery::mock(WhatsappGroupGatewayClient::class);
        $client->shouldReceive('sendPoll')->andReturn('POLL-1')->byDefault();
        $ticket = $this->ticketService($gateway);

        return new OutageGroupConversationService($gateway, $client, new WhatsappGroupRouter, new IncidentLocationService, $this->notifierMock(), $this->inquiryMock(), $ticket, new OutageGroupMessenger($gateway));
    }

    public function test_selesai_bertiket_satu_balasan_grup(): void
    {
        // v0.10.7 (K3) — SELESAI hanya oleh pengambil: taker = teknisi ini.
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        Technician::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $user->id, 'phone' => '6281234567890', 'status' => 'active']);

        $incident = $this->incident([
            'code' => 'G0103',
            'scope_type' => OutageScopeType::Customer->value,
            'group_state' => OutageGroupState::Working->value,
            'ticket_status' => OutageIncident::TICKET_IN_PROGRESS,
            'ticket_opened_at' => now(),
            'ticket_assigned_user_id' => $user->id,
        ]);

        $sent = [];
        $this->serviceCapturingRealTicket($sent)->handleGroupAnswer($this->group, 'G0103 SELESAI', [], [], ['phone' => '081234567890', 'push_name' => 'Teknisi A'], null, null);

        $this->assertCount(1, $sent); // TEPAT satu balasan (bukan dua)
        $this->assertStringContainsString('ditandai SELESAI', $sent[0]);
        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_DONE, $incident->ticket_status);
    }

    public function test_selesai_tanpa_tiket_satu_balasan_grup(): void
    {
        $incident = $this->incident([
            'code' => 'G0104',
            'group_state' => OutageGroupState::Working->value,
        ]);

        $sent = [];
        $this->serviceCapturingRealTicket($sent)->handleGroupAnswer($this->group, 'G0104 SELESAI', [], [], ['phone' => '081234567890'], null, null);

        $this->assertCount(1, $sent);
        $this->assertStringContainsString('dilaporkan SELESAI', $sent[0]);
        $incident->refresh();
        $this->assertNull($incident->ticket_status);
    }
}
