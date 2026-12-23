<?php

namespace App\Services\Whatsapp;

use App\Enums\WhatsappBotState;
use App\Models\WhatsappBotSession;
use App\Support\WhatsappPhone;

/**
 * v0.29.3 — kelola sesi percakapan bot (tabel whatsapp_bot_sessions, satu baris
 * per tenant+nomor). Idle percakapan (expires_at lewat) → state di-reset, baris
 * dipertahankan (jeda CS bisa masih berlaku). Retensi >30 hari = command
 * whatsapp:prune-bot-sessions.
 */
class WhatsappBotSessionService
{
    public function find(int $tenantId, string $phone): ?WhatsappBotSession
    {
        return WhatsappBotSession::query()
            ->where('tenant_id', $tenantId)
            ->where('phone_number', WhatsappPhone::normalize($phone))
            ->first();
    }

    /**
     * Mulai / timpa sesi percakapan aktif untuk nomor ini (idle di-reset penuh).
     *
     * @param  array<string, mixed>  $context
     */
    public function start(int $tenantId, string $phone, ?int $customerId, WhatsappBotState $state, array $context, int $idleMinutes): WhatsappBotSession
    {
        $session = $this->row($tenantId, $phone);
        $session->fill([
            'customer_id' => $customerId,
            'state' => $state->value,
            'context' => $context,
            'expires_at' => now()->addMinutes($idleMinutes),
            'last_inbound_at' => now(),
        ])->save();

        return $session;
    }

    /**
     * Lanjutkan sesi: ubah state + merge context, reset idle.
     *
     * @param  array<string, mixed>  $mergeContext
     */
    public function advance(WhatsappBotSession $session, WhatsappBotState $state, array $mergeContext, int $idleMinutes): WhatsappBotSession
    {
        $session->fill([
            'state' => $state->value,
            'context' => array_merge((array) ($session->context ?? []), $mergeContext),
            'expires_at' => now()->addMinutes($idleMinutes),
            'last_inbound_at' => now(),
        ])->save();

        return $session;
    }

    /** Akhiri percakapan (state/context/idle dikosongkan); jeda CS DIPERTAHANKAN. */
    public function endConversation(WhatsappBotSession $session): void
    {
        $session->fill([
            'state' => null,
            'context' => null,
            'expires_at' => null,
        ])->save();
    }

    /**
     * Jeda bot untuk nomor ini (serah ke CS / staf membalas manual). Percakapan
     * diakhiri; paused_until diset ke depan. Idempoten (firstOrCreate baris).
     */
    public function pause(int $tenantId, string $phone, int $minutes, ?int $customerId = null): WhatsappBotSession
    {
        $session = $this->row($tenantId, $phone);
        $session->fill([
            'customer_id' => $customerId ?? $session->customer_id,
            'state' => null,
            'context' => null,
            'expires_at' => null,
            'paused_until' => now()->addMinutes(max(1, $minutes)),
        ])->save();

        return $session;
    }

    public function clearPause(WhatsappBotSession $session): void
    {
        if ($session->paused_until !== null) {
            $session->update(['paused_until' => null]);
        }
    }

    public function markInbound(WhatsappBotSession $session): void
    {
        $session->update(['last_inbound_at' => now()]);
    }

    private function row(int $tenantId, string $phone): WhatsappBotSession
    {
        return WhatsappBotSession::query()->firstOrNew([
            'tenant_id' => $tenantId,
            'phone_number' => WhatsappPhone::normalize($phone),
        ]);
    }
}
