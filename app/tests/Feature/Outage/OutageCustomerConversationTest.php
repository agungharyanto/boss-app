<?php

namespace Tests\Feature\Outage;

use App\Enums\CustomerStatus;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Enums\WhatsappEventType;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerConversation;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappMessageTemplate;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Network\Outage\OutageCustomerConversationService;
use App\Support\WhatsappPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * v0.10.5 — OutageCustomerConversationService: parser, balasan (1/2/3/4/durasi/
 * tak dikenali/bantuan), follow-up, timer (timeout→tiket, ETA→follow-up→tiket,
 * pulih→tutup), routing (nomor dengan percakapan outage vs alur lama), tiket.
 */
class OutageCustomerConversationTest extends TestCase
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

    private function service(): OutageCustomerConversationService
    {
        return app(OutageCustomerConversationService::class);
    }

    // ── parser murni ────────────────────────────────────────────────────────

    public function test_parse_inquiry_reply(): void
    {
        $p = fn ($t) => OutageCustomerConversationService::parseInquiryReply($t);

        $this->assertSame('power', $p('1')['answer']);
        $this->assertSame('intentional', $p('2')['answer']);
        $this->assertSame('short', $p('2')['intent']);
        $this->assertSame('long', $p('3')['intent']);
        $this->assertSame('none', $p('4')['answer']);
        $this->assertSame('duration', $p('2 jam')['intent']);
        $this->assertSame(120, $p('2 jam')['eta_minutes']);
        $this->assertSame(90, $p('90 menit')['eta_minutes']);
        $this->assertSame('power', $p('listrik padam')['answer']);
        $this->assertSame('power', $p('mati lampu')['answer']);
        $this->assertSame('none', $p('tidak tahu')['answer']);
        $this->assertSame('intentional', $p('sebentar')['answer']);
        $this->assertNull($p('xyz'));
        $this->assertNull($p(''));
    }

    public function test_parse_followup_reply(): void
    {
        $p = fn ($t) => OutageCustomerConversationService::parseFollowupReply($t);
        $this->assertSame('sudah', $p('1'));
        $this->assertSame('sudah', $p('sudah'));
        $this->assertSame('belum', $p('2'));
        $this->assertSame('belum', $p('belum'));
        $this->assertNull($p('mungkin'));
    }

    // ── fixtures ──────────────────────────────────────────────────────────

    private function tenant(): Tenant
    {
        $tenant = Tenant::factory()->create();
        OutageSetting::forTenant($tenant->id)->update(['customer_notify_mode' => 'uji']);
        WorkOrderDispatchSettings::forTenant($tenant->id)->update([
            'invoice_pdf_test_recipient' => self::TEST_NUMBER,
        ]);
        foreach ([
            WhatsappEventType::OutageCustomerInquiry->value => 'Putus sejak {down_at}. {customer_name} — {company_name} CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryAck->value => '{customer_name}: {jawaban}. {tindak_lanjut} — {company_name} CS {cs_number}',
            WhatsappEventType::OutageCustomerInquiryFollowup->value => '{customer_name} modem nyala? 1/2 — {company_name}',
            WhatsappEventType::OutageCustomerInquiryClosed->value => '{customer_name} normal. — {company_name} CS {cs_number}',
        ] as $event => $content) {
            WhatsappMessageTemplate::create(['tenant_id' => $tenant->id, 'reseller_id' => null, 'event_type' => $event, 'content' => $content, 'is_active' => true]);
        }

        return $tenant;
    }

    /** @return array{0: Customer, 1: OutageIncident, 2: OutageCustomerConversation} */
    private function buildConversation(Tenant $tenant, string $state = 'asked', array $convOverrides = []): array
    {
        $customer = Customer::factory()->create(['tenant_id' => $tenant->id, 'reseller_id' => null, 'status' => CustomerStatus::Aktif, 'phone_number' => '0812'.random_int(1000000, 9999999)]);
        $sub = Subscription::factory()->create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'reseller_id' => null]);
        CustomerLinkState::create(['tenant_id' => $tenant->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id, 'status' => 'down']);
        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id, 'code' => 'G'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'scope_type' => OutageScopeType::Customer->value, 'scope_key' => (string) $sub->id,
            'scope_label' => 'TEST — Uji Pertanyaan Pelanggan', 'status' => OutageStatus::Open->value,
            'verified' => true, 'held' => true, 'affected_count' => 1, 'opened_at' => now(),
        ]);
        OutageIncidentCustomer::create(['incident_id' => $incident->id, 'customer_id' => $customer->id, 'subscription_id' => $sub->id, 'down_at' => now()]);
        $conv = OutageCustomerConversation::create(array_merge([
            'tenant_id' => $tenant->id, 'incident_id' => $incident->id, 'customer_id' => $customer->id,
            'recipient_phone' => WhatsappPhone::normalize(self::TEST_NUMBER), 'is_test' => true,
            'state' => $state, 'asked_at' => now(),
        ], $convOverrides));

        return [$customer, $incident, $conv];
    }

    // ── balasan ──────────────────────────────────────────────────────────

    public function test_balas_1_listrik_padam_konfirmasi(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant);

        $handled = $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);

        $this->assertTrue($handled);
        $conv->refresh();
        $this->assertSame('answered_waiting', $conv->state);
        $this->assertSame('power', $conv->answer);
        $this->assertDatabaseHas('whatsapp_message_logs', ['event_type' => WhatsappEventType::OutageCustomerInquiryAck->value, 'is_test' => true]);
    }

    public function test_balas_2_sengaja_set_eta(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '2', null);

        $conv->refresh();
        $this->assertSame('answered_waiting', $conv->state);
        $this->assertSame('intentional', $conv->answer);
        $this->assertNotNull($conv->eta_at);
        $this->assertEqualsWithDelta(60, now()->diffInMinutes($conv->eta_at, false), 1);
    }

    public function test_balas_4_tidak_tahu_buat_tiket(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '4', null);

        $conv->refresh();
        $incident->refresh();
        $this->assertTrue((bool) $conv->ticket_triggered);
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status);
    }

    public function test_balasan_tak_dikenali_kirim_ulang_maks(): void
    {
        $tenant = $this->tenant();
        OutageSetting::forTenant($tenant->id)->update(['inquiry_max_help_resend' => 2]);
        [,, $conv] = $this->buildConversation($tenant);

        $this->service()->handleInboundReply(self::TEST_NUMBER, 'apa ya', null);
        $this->service()->handleInboundReply(self::TEST_NUMBER, 'hmm', null);
        $this->service()->handleInboundReply(self::TEST_NUMBER, 'zzz', null); // ke-3 → diam

        $conv->refresh();
        $this->assertSame(2, $conv->help_sent_count);
        // 2 kirim ulang pertanyaan (bukan 3).
        $this->assertSame(2, WhatsappMessageLog::where('event_type', WhatsappEventType::OutageCustomerInquiry->value)->count());
    }

    public function test_followup_sudah_lalu_masih_down_jadi_tiket(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'awaiting_followup', ['answer' => 'intentional', 'followup_sent_at' => now()]);

        // Balas "sudah" → recheck 15 menit.
        $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);
        $conv->refresh();
        $this->assertSame('answered_waiting', $conv->state);
        $this->assertNotNull($conv->eta_at);

        // 16 menit kemudian, masih down (TEST) → tiket.
        Carbon::setTestNow(now()->addMinutes(16));
        $this->service()->tick($tenant->id);
        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status);
    }

    // ── timer ──────────────────────────────────────────────────────────────

    public function test_timeout_tanpa_jawaban_jadi_tiket(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'asked', ['asked_at' => now()->subMinutes(31)]);

        $res = $this->service()->tick($tenant->id);

        $conv->refresh();
        $incident->refresh();
        $this->assertSame('expired', $conv->state);
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status);
        $this->assertSame(1, $res['tickets']);
    }

    public function test_eta_lewat_memicu_followup(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant, 'answered_waiting', [
            'answer' => 'intentional', 'eta_at' => now()->subMinute(), 'followup_sent_at' => null,
        ]);

        $res = $this->service()->tick($tenant->id);

        $conv->refresh();
        $this->assertSame('awaiting_followup', $conv->state);
        $this->assertNotNull($conv->followup_sent_at);
        $this->assertSame(1, $res['followups']);
        $this->assertDatabaseHas('whatsapp_message_logs', ['event_type' => WhatsappEventType::OutageCustomerInquiryFollowup->value]);
    }

    public function test_pulih_menutup_percakapan_dengan_pesan_normal(): void
    {
        $tenant = $this->tenant();
        [,$incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'intentional']);
        $incident->update(['status' => OutageStatus::Resolved->value, 'resolved_at' => now()]);

        $res = $this->service()->tick($tenant->id);

        $conv->refresh();
        $this->assertSame('closed', $conv->state);
        $this->assertSame('recovered', $conv->closed_reason);
        $this->assertSame(1, $res['closed']);
        $this->assertDatabaseHas('whatsapp_message_logs', ['event_type' => WhatsappEventType::OutageCustomerInquiryClosed->value]);
    }

    // ── routing ──────────────────────────────────────────────────────────

    public function test_nomor_tanpa_percakapan_outage_tidak_ditangani(): void
    {
        $this->tenant();
        $handled = $this->service()->handleInboundReply('081200000000', '1', null);
        $this->assertFalse($handled); // → alur japri lama berjalan apa adanya
    }

    // ── tiket AMBIL/SELESAI reopen via tick ───────────────────────────────

    public function test_tiket_selesai_masih_down_dibuka_lagi(): void
    {
        $tenant = $this->tenant();
        [,$incident] = $this->buildConversation($tenant, 'expired', ['answer' => 'unknown', 'ticket_triggered' => true]);
        $incident->update([
            'ticket_status' => OutageIncident::TICKET_DONE,
            'ticket_opened_at' => now()->subHour(),
            'ticket_closed_at' => now()->subMinutes(11),
        ]);

        $this->service()->tick($tenant->id);

        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status);
    }

    // ── ralat jawaban (v0.10.5 perbaikan) ─────────────────────────────────

    public function test_ralat_1_ke_2_membuat_eta_dan_ack_diperbarui(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'power', 'answer_signature' => 'power']);

        $handled = $this->service()->handleInboundReply(self::TEST_NUMBER, '2', null);

        $this->assertTrue($handled);
        $conv->refresh();
        $this->assertSame('intentional', $conv->answer);
        $this->assertSame('intentional:short', $conv->answer_signature);
        $this->assertNotNull($conv->eta_at);
        $ack = WhatsappMessageLog::where('event_type', WhatsappEventType::OutageCustomerInquiryAck->value)->latest('id')->first();
        $this->assertStringContainsString('Jawaban Anda kami perbarui:', $ack->rendered_content);
    }

    public function test_ralat_2_ke_1_membatalkan_eta(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'intentional', 'answer_signature' => 'intentional:short', 'eta_at' => now()->addHour()]);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);

        $conv->refresh();
        $this->assertSame('power', $conv->answer);
        $this->assertNull($conv->eta_at);
    }

    public function test_ralat_1_ke_4_membuat_tiket(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'power', 'answer_signature' => 'power']);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '4', null);

        $conv->refresh();
        $incident->refresh();
        $this->assertSame('none', $conv->answer);
        $this->assertSame(OutageIncident::TICKET_OPEN, $incident->ticket_status);
    }

    public function test_ralat_4_ke_1_tiket_belum_diambil_dibatalkan(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'none', 'answer_signature' => 'none', 'ticket_triggered' => true]);
        $incident->update(['ticket_status' => OutageIncident::TICKET_OPEN, 'ticket_opened_at' => now()]);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);

        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_CANCELLED, $incident->ticket_status);
        $this->assertNotNull($incident->ticket_closed_at);
    }

    public function test_ralat_4_ke_1_tiket_sudah_diambil_dibiarkan(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'none', 'answer_signature' => 'none', 'ticket_triggered' => true]);
        $incident->update(['ticket_status' => OutageIncident::TICKET_IN_PROGRESS, 'ticket_opened_at' => now(), 'ticket_assigned_label' => 'Teknisi A']);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);

        $incident->refresh();
        $this->assertSame(OutageIncident::TICKET_IN_PROGRESS, $incident->ticket_status); // dibiarkan
    }

    public function test_jawaban_sama_diulang_tanpa_balasan(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'power', 'answer_signature' => 'power']);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '1', null);

        $this->assertSame(0, WhatsappMessageLog::where('event_type', WhatsappEventType::OutageCustomerInquiryAck->value)->count());
        $this->assertDatabaseHas('outage_incident_events', ['incident_id' => $incident->id, 'kind' => 'customer_inquiry_repeat']);
    }

    public function test_pesan_tak_dikenali_setelah_menjawab_diteruskan_ke_alur_lama(): void
    {
        $tenant = $this->tenant();
        [, $incident, $conv] = $this->buildConversation($tenant, 'answered_waiting', ['answer' => 'power', 'answer_signature' => 'power']);

        $handled = $this->service()->handleInboundReply(self::TEST_NUMBER, 'halo mas', null);

        $this->assertFalse($handled); // diteruskan ke cabang berikut routeToConversationOrFallback
        $this->assertSame(0, WhatsappMessageLog::count()); // tanpa pesan bantuan/ack
        $this->assertDatabaseHas('outage_incident_events', ['incident_id' => $incident->id, 'kind' => 'customer_inquiry_passthrough']);
    }

    public function test_awaiting_followup_angka_3_dianggap_ralat(): void
    {
        $tenant = $this->tenant();
        [,, $conv] = $this->buildConversation($tenant, 'awaiting_followup', ['answer' => 'intentional', 'answer_signature' => 'intentional:short', 'followup_sent_at' => now()]);

        $this->service()->handleInboundReply(self::TEST_NUMBER, '3', null);

        $conv->refresh();
        $this->assertSame('intentional', $conv->answer);
        $this->assertSame('intentional:long', $conv->answer_signature);
        $this->assertSame('answered_waiting', $conv->state);
    }

    public function test_awaiting_followup_tak_dikenali_diteruskan(): void
    {
        $tenant = $this->tenant();
        $this->buildConversation($tenant, 'awaiting_followup', ['answer' => 'intentional', 'answer_signature' => 'intentional:short', 'followup_sent_at' => now()]);

        $handled = $this->service()->handleInboundReply(self::TEST_NUMBER, 'terima kasih', null);

        $this->assertFalse($handled);
    }
}
