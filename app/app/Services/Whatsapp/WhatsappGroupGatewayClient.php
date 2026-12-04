<?php

namespace App\Services\Whatsapp;

use App\Support\WhatsappHmac;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.3 — panggilan gateway SINKRON khusus alur grup gangguan 2 arah:
 *
 *  - sendPoll(): kirim poll ke grup DAN tangkap poll_message_id-nya seketika.
 *    HARUS sinkron (bukan lewat SendWhatsappGroupMessageJob yang async) karena
 *    jawaban poll (webhook poll_vote) mereferensikan poll_message_id — tanpa
 *    menyimpannya saat kirim, vote tidak bisa dicocokkan ke insiden.
 *  - syncInboundAllowlist(): PUT daftar JID grup yang boleh diteruskan ke
 *    webhook (gateway tidak menarik config dari Laravel).
 *
 * Pola HMAC identik SendWhatsappGroupMessageJob::sendToGateway (json_encode
 * dulu, sign string MENTAH itu, Http::withBody — BUKAN Http::post($url,$data)
 * yang re-encode sendiri). Kegagalan = return null/false + Log::warning,
 * TIDAK pernah throw (pemanggil OutageGroupConversationService memperlakukan
 * null sebagai "belum terkirim" dan mencoba lagi siklus berikutnya).
 */
class WhatsappGroupGatewayClient
{
    public function __construct(private readonly WhatsappHmac $hmac) {}

    /**
     * Kirim poll ke grup. Mengembalikan poll_message_id, atau null bila gagal.
     *
     * @param  list<string>  $options
     */
    public function sendPoll(string $sessionKey, string $groupJid, string $question, array $options, int $selectableCount = 1): ?string
    {
        $baseUrl = config('services.whatsapp_gateway.url');
        if ($baseUrl === null || $baseUrl === '') {
            Log::warning('outage group poll: services.whatsapp_gateway.url belum dikonfigurasi');

            return null;
        }

        $body = json_encode([
            'group_jid' => $groupJid,
            'question' => $question,
            'options' => array_values($options),
            'selectable_count' => $selectableCount,
        ], JSON_THROW_ON_ERROR);

        $timestamp = time();

        try {
            $response = Http::withBody($body, 'application/json')
                ->withHeaders([
                    'X-Whatsapp-Timestamp' => (string) $timestamp,
                    'X-Whatsapp-Signature' => $this->hmac->sign($body, $timestamp),
                ])
                ->timeout(35)
                ->post(rtrim((string) $baseUrl, '/')."/sessions/{$sessionKey}/send-group-poll");
        } catch (\Throwable $e) {
            Log::warning('outage group poll: gagal kontak gateway', ['sessionKey' => $sessionKey, 'err' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('outage group poll: gateway menolak', ['sessionKey' => $sessionKey, 'status' => $response->status()]);

            return null;
        }

        $pollId = $response->json('poll_message_id');

        return is_string($pollId) && $pollId !== '' ? $pollId : null;
    }

    /**
     * Sinkronkan allowlist JID grup inbound ke gateway (wholesale replace).
     *
     * @param  list<string>  $jids
     */
    public function syncInboundAllowlist(array $jids): bool
    {
        $baseUrl = config('services.whatsapp_gateway.url');
        if ($baseUrl === null || $baseUrl === '') {
            Log::warning('outage allowlist sync: services.whatsapp_gateway.url belum dikonfigurasi');

            return false;
        }

        $body = json_encode(['jids' => array_values($jids)], JSON_THROW_ON_ERROR);
        $timestamp = time();

        try {
            $response = Http::withBody($body, 'application/json')
                ->withHeaders([
                    'X-Whatsapp-Timestamp' => (string) $timestamp,
                    'X-Whatsapp-Signature' => $this->hmac->sign($body, $timestamp),
                ])
                ->timeout(15)
                ->put(rtrim((string) $baseUrl, '/').'/groups/inbound-allowlist');
        } catch (\Throwable $e) {
            Log::warning('outage allowlist sync: gagal kontak gateway', ['err' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('outage allowlist sync: gateway menolak', ['status' => $response->status()]);

            return false;
        }

        return true;
    }
}
