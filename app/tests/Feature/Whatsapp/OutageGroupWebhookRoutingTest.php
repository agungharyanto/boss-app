<?php

namespace Tests\Feature\Whatsapp;

use App\Enums\WhatsappEventType;
use App\Models\OutageSetting;
use App\Models\Tenant;
use App\Models\WhatsappGroupRoute;
use App\Models\WhatsappNotificationGroup;
use App\Services\Network\Outage\OutageGroupConversationService;
use App\Support\WhatsappHmac;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

/**
 * v0.10.3 — pesan/vote grup gangguan diintersep SEBELUM routeToConversationOrFallback
 * (tidak membalas japri); grup tak terdaftar diabaikan.
 */
class OutageGroupWebhookRoutingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private WhatsappNotificationGroup $group;

    private string $groupJid = '120363000000000001@g.us';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp_gateway.hmac_secret' => 'test-shared-secret']);

        $this->tenant = Tenant::factory()->create();
        $this->group = WhatsappNotificationGroup::create([
            'tenant_id' => $this->tenant->id,
            'session_key' => 'direct',
            'jid' => $this->groupJid,
            'label' => 'TEST Gangguan',
            'is_default' => true,
            'is_active' => true,
        ]);
        WhatsappGroupRoute::create([
            'tenant_id' => $this->tenant->id,
            'category' => WhatsappEventType::OutageGroupAlert->value,
            'group_id' => $this->group->id,
        ]);
        OutageSetting::forTenant($this->tenant->id)->update(['group_alert_enabled' => true]);
    }

    private function postSigned(array $payload): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();
        $signature = (new WhatsappHmac('test-shared-secret'))->sign($body, $timestamp);

        return $this->call('POST', '/api/v1/whatsapp/webhook/incoming-message', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Whatsapp-Signature' => $signature,
            'HTTP_X-Whatsapp-Timestamp' => (string) $timestamp,
        ], $body);
    }

    public function test_pesan_teks_grup_gangguan_dirutekan_ke_handler_bukan_japri(): void
    {
        $mock = Mockery::mock(OutageGroupConversationService::class);
        $mock->shouldReceive('handleGroupAnswer')->once();
        $this->instance(OutageGroupConversationService::class, $mock);

        $this->postSigned([
            'session_key' => 'direct',
            'sender_phone' => '081234567890',
            'is_group' => true,
            'chat_jid' => $this->groupJid,
            'text' => 'G0001 YA 60',
            'message_id' => 'MSG-GROUP-1',
            'timestamp' => time(),
            'push_name' => 'Firman',
        ])->assertOk();

        // Pesan grup tetap tersimpan (audit), customer_id null.
        $this->assertDatabaseHas('whatsapp_incoming_messages', [
            'message_id' => 'MSG-GROUP-1',
            'chat_jid' => $this->groupJid,
        ]);
    }

    public function test_poll_vote_dirutekan_dengan_nama_opsi(): void
    {
        $mock = Mockery::mock(OutageGroupConversationService::class);
        $mock->shouldReceive('handleGroupAnswer')
            ->once()
            ->with(
                Mockery::type(WhatsappNotificationGroup::class),
                null,
                [OutageGroupConversationService::OPT_YA_60],
                [],
                Mockery::type('array'),
                'POLL-1',
                null,
            );
        $this->instance(OutageGroupConversationService::class, $mock);

        $this->postSigned([
            'session_key' => 'direct',
            'sender_phone' => '081234567890',
            'is_group' => true,
            'type' => 'poll_vote',
            'chat_jid' => $this->groupJid,
            'text' => '',
            'message_id' => 'MSG-VOTE-1',
            'timestamp' => time(),
            'push_name' => 'Firman',
            'poll_message_id' => 'POLL-1',
            'selected_options' => [OutageGroupConversationService::OPT_YA_60],
        ])->assertOk();
    }

    public function test_grup_tak_terdaftar_diabaikan(): void
    {
        $mock = Mockery::mock(OutageGroupConversationService::class);
        $mock->shouldReceive('handleGroupAnswer')->never();
        $this->instance(OutageGroupConversationService::class, $mock);

        $this->postSigned([
            'session_key' => 'direct',
            'sender_phone' => '081234567890',
            'is_group' => true,
            'chat_jid' => '120363999999999999@g.us', // tidak terdaftar
            'text' => 'G0001 YA 60',
            'message_id' => 'MSG-GROUP-OTHER',
            'timestamp' => time(),
            'push_name' => 'Orang',
        ])->assertOk();

        // Tetap tersimpan, tapi tidak dirutekan ke handler gangguan.
        $this->assertDatabaseHas('whatsapp_incoming_messages', ['message_id' => 'MSG-GROUP-OTHER']);
    }
}
