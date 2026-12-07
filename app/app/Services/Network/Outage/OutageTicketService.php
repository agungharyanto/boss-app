<?php

namespace App\Services\Network\Outage;

use App\Enums\WhatsappEventType;
use App\Models\OutageIncident;
use App\Models\OutageIncidentEvent;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Support\Outage\OutageLink;

/**
 * v0.10.5 — tiket gangguan minimal (Terbuka → Ditangani → Selesai) pada
 * outage_incidents. Dibuka dari alur pelanggan (OutageCustomerConversationService)
 * dan dikendalikan dari grup teknisi (G#### AMBIL / G#### SELESAI, lewat
 * OutageGroupConversationService). Pesan grup dirutekan WhatsappGroupRouter::
 * resolveStrict (TIDAK fallback ke grup Support default) — bila tak ada route,
 * tiket tetap dibuat di DB tapi pesan grup dilewati (dicatat event).
 */
class OutageTicketService
{
    public function __construct(
        private readonly WhatsappGatewayService $gateway,
        private readonly WhatsappGroupRouter $router,
        private readonly IncidentLocationService $location,
    ) {}

    /**
     * Buka tiket (idempoten — tak membuka ulang bila sudah open/in_progress).
     * Mengirim pesan grup berisi link detail + instruksi AMBIL.
     */
    public function open(OutageIncident $incident, string $reason, ?string $customerName = null): void
    {
        if (in_array($incident->ticket_status, [OutageIncident::TICKET_OPEN, OutageIncident::TICKET_IN_PROGRESS], true)) {
            return; // sudah ada tiket aktif
        }

        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_opened_at' => now(),
            'ticket_closed_at' => null,
        ])->save();

        $this->logEvent($incident, 'system', 'ticket_opened', "Tiket {$incident->code} dibuka — {$reason}.");

        $who = $customerName !== null && $customerName !== '' ? $customerName : $this->location->label($incident);
        $link = OutageLink::detail($incident->code);
        $msg = "🎫 Tiket {$incident->code} · {$this->location->label($incident)} · {$who} — {$reason}."
            ."\nAmbil: {$incident->code} AMBIL."
            ."\nDetail: {$link}";
        $this->sendGroup($incident, $msg);
    }

    /** G#### AMBIL → Ditangani + penanggung jawab. */
    public function assign(OutageIncident $incident, array $identity): void
    {
        $label = $this->who($identity);
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_IN_PROGRESS,
            'ticket_assigned_user_id' => $identity['user_id'] ?? null,
            'ticket_assigned_label' => $label,
        ])->save();

        $this->logEvent($incident, 'technician', 'ticket_assigned', "Tiket {$incident->code} diambil {$label}.", $identity);
        $this->sendGroup($incident, "Diterima — tiket {$incident->code} ditangani oleh {$label}.");
    }

    /**
     * G#### SELESAI pada insiden bertiket → Selesai. $announce=false saat
     * dipanggil dari alur SELESAI grup yang sudah mengirim SATU balasan gabungan
     * sendiri (hindari balasan ganda) — hanya perbarui status + catat event.
     */
    public function markDone(OutageIncident $incident, array $identity, bool $announce = true): void
    {
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_DONE,
            'ticket_closed_at' => now(),
        ])->save();

        $label = $this->who($identity);
        $this->logEvent($incident, 'technician', 'ticket_done', "Tiket {$incident->code} ditandai selesai oleh {$label}.", $identity);
        if ($announce) {
            $this->sendGroup($incident, "Diterima — tiket {$incident->code} ditandai SELESAI oleh {$label}. Kami pantau pemulihannya.");
        }
    }

    /** Tiket yang sudah done tapi pelanggan masih down → dibuka lagi + peringatan. */
    public function reopen(OutageIncident $incident, string $reason): void
    {
        $incident->forceFill([
            'ticket_status' => OutageIncident::TICKET_OPEN,
            'ticket_closed_at' => null,
        ])->save();

        $this->logEvent($incident, 'system', 'ticket_reopened', "Tiket {$incident->code} dibuka lagi — {$reason}.");
        $link = OutageLink::detail($incident->code);
        $this->sendGroup($incident, "⚠️ Tiket {$incident->code} dibuka lagi — {$reason}. Ambil: {$incident->code} AMBIL. Detail: {$link}");
    }

    /** Tiket aktif (belum done) yang masih bisa di-AMBIL/SELESAI dari grup. */
    public function hasActiveTicket(OutageIncident $incident): bool
    {
        return in_array($incident->ticket_status, [OutageIncident::TICKET_OPEN, OutageIncident::TICKET_IN_PROGRESS], true);
    }

    /**
     * v0.10.5 (ralat) — pelanggan meralat jawaban dari "tidak tahu" ke 1/2/3.
     * Tiket yang BELUM diambil teknisi (open) → ditutup "dibatalkan"; yang sudah
     * diambil (in_progress) → DIBIARKAN + info grup minta konfirmasi.
     *
     * @return string 'cancelled' | 'kept_taken' | 'none'
     */
    public function cancelUntaken(OutageIncident $incident, string $reason): string
    {
        if ($incident->ticket_status === OutageIncident::TICKET_OPEN) {
            $incident->forceFill([
                'ticket_status' => OutageIncident::TICKET_CANCELLED,
                'ticket_closed_at' => now(),
            ])->save();
            $this->logEvent($incident, 'system', 'ticket_cancelled', "Tiket {$incident->code} dibatalkan — {$reason}.");
            $this->sendGroup($incident, "Tiket {$incident->code} dibatalkan — {$reason}.");

            return 'cancelled';
        }

        if ($incident->ticket_status === OutageIncident::TICKET_IN_PROGRESS) {
            $this->logEvent($incident, 'system', 'ticket_ralat_kept', "Pelanggan meralat ({$reason}) tapi tiket {$incident->code} sudah diambil — dibiarkan, minta konfirmasi.");
            $this->sendGroup($incident, "⚠️ Pelanggan meralat jawaban ({$reason}) untuk {$incident->code}, tapi tiket sudah diambil ".($incident->ticket_assigned_label ? $incident->ticket_assigned_label : '').' — mohon konfirmasi lapangan.');

            return 'kept_taken';
        }

        return 'none';
    }

    private function sendGroup(OutageIncident $incident, string $text): void
    {
        $group = $this->router->resolveStrict($incident->tenant_id, WhatsappEventType::OutageGroupAlert->value);
        if ($group === null) {
            $this->logEvent($incident, 'system', 'ticket_group_skipped', 'Pesan tiket ke grup dilewati — belum ada route grup gangguan.');

            return;
        }

        $this->gateway->buildAndQueueForGroup(
            WhatsappEventType::OutageGroupAlert,
            $incident->tenant_id,
            $group->jid,
            ['outage_message' => $text],
            $group->session_key,
        );
    }

    /** @param array<string, mixed> $identity */
    private function who(array $identity): string
    {
        return $identity['technician_name']
            ?? $identity['push_name']
            ?? (($identity['phone_last4'] ?? null) !== null ? '...'.$identity['phone_last4'] : 'teknisi');
    }

    private function logEvent(OutageIncident $incident, string $actorType, string $kind, string $body, ?array $meta = null): void
    {
        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => $actorType,
            'actor_user_id' => $meta['user_id'] ?? null,
            'kind' => $kind,
            'body' => $body,
            'meta' => $meta,
        ]);
    }
}
