<?php

namespace App\Services\Network\Outage;

use App\Enums\WhatsappEventType;
use App\Models\OutageIncident;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\OutageTicketDigest;
use App\Models\WhatsappNotificationGroup;
use App\Services\Whatsapp\WhatsappGroupRouter;
use App\Services\Whatsapp\WhatsappSessionService;
use App\Support\Outage\OutageLink;
use Illuminate\Support\Facades\Cache;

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
        private readonly OutageGroupMessenger $messenger,
        private readonly WhatsappGroupRouter $router,
        private readonly IncidentLocationService $location,
        private readonly TicketAssigneeResolver $assignees,
        private readonly WhatsappSessionService $sessions,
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

        // v0.10.7 (K2) — tentukan + simpan teknisi tertugas.
        $assignees = $this->assignees->resolve($incident);
        $incident->forceFill(['ticket_assignees' => $assignees])->save();

        $this->logEvent($incident, 'system', 'ticket_opened', "Tiket {$incident->code} dibuka — {$reason}.");

        // v0.10.7 (K4) — burst: > threshold tiket baru dalam window menit →
        // tahan pesan individual, gabungkan ke ringkasan (dikirim per menit oleh
        // sendPendingDigest).
        if ($this->shouldDigest($incident)) {
            $digest = $this->pendingDigestFor($incident->tenant_id);
            $incident->forceFill(['ticket_digest_id' => $digest->id])->save();
            $this->logEvent($incident, 'system', 'ticket_held_for_digest', "Tiket {$incident->code} ditahan untuk ringkasan massal.");

            return;
        }

        $group = $this->group($incident);
        if ($group === null) {
            return;
        }

        $label = $this->location->label($incident);
        $link = OutageLink::detail($incident->code);

        // @mention teknisi tertugas yang ADALAH peserta grup; sisanya nama saja.
        [$mentionLine, $mentionPhones] = $this->mentionAssignees($incident, $group, $assignees);

        // v0.29.3 (perbaikan E) — untuk insiden scope Customer, label() SUDAH =
        // nama pelanggan (scope_label); jangan tulis lagi lewat $customerName
        // (dulu jadi "· Agung · Agung"). Hanya tambahkan pelapor bila berbeda
        // dari label (mis. scope vlan/odp yang label-nya lokasi, bukan nama).
        $who = $customerName !== null && $customerName !== '' && $customerName !== $label
            ? ' · '.$customerName
            : '';

        $msg = "🎫 Tiket {$incident->code} · {$label}{$who} — {$reason}.";
        if ($mentionLine !== '') {
            $msg .= "\nTeknisi: {$mentionLine}";
        }
        $msg .= "\nAmbil: {$incident->code} AMBIL."
            ."\nDetail: {$link}";

        // Pesan tiket PERTAMA — jadi induk reply pesan tiket berikutnya.
        $this->messenger->sendTicketMessage($incident, $group, $msg, $mentionPhones);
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

    /** v0.10.7 — balasan grup ter-threading (dipakai K3 dari handler command). */
    public function replyGroup(OutageIncident $incident, string $text): void
    {
        $this->sendGroup($incident, $text);
    }

    // ---- K4 ringkasan tiket massal -------------------------------------

    /** Burst: tiket baru dalam window > threshold → tahan untuk ringkasan. */
    private function shouldDigest(OutageIncident $incident): bool
    {
        $setting = OutageSetting::forTenant($incident->tenant_id);
        $threshold = (int) ($setting->ticket_digest_threshold ?? 5);
        $window = (int) ($setting->ticket_digest_window_minutes ?? 5);
        if ($threshold <= 0) {
            return false;
        }

        $recent = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $incident->tenant_id)
            ->whereNotNull('ticket_opened_at')
            ->where('ticket_opened_at', '>=', now()->subMinutes($window))
            ->count();

        return $recent > $threshold;
    }

    /** Digest terbuka (belum terkirim) untuk tenant; buat bila belum ada. */
    private function pendingDigestFor(int $tenantId): OutageTicketDigest
    {
        $digest = OutageTicketDigest::where('tenant_id', $tenantId)
            ->whereNull('message_log_id')
            ->orderBy('id')
            ->first();

        return $digest ?? OutageTicketDigest::create(['tenant_id' => $tenantId]);
    }

    /**
     * v0.10.7 (K4) — kirim SATU ringkasan untuk tiket tertahan (dipanggil tiap
     * menit oleh OutageGroupConversationService::tick). Menyimpan log sbg induk
     * reply (message_log_id → group_message_id setelah dipanen).
     */
    public function sendPendingDigest(int $tenantId, WhatsappNotificationGroup $group): void
    {
        $digest = OutageTicketDigest::where('tenant_id', $tenantId)
            ->whereNull('message_log_id')
            ->orderBy('id')
            ->first();
        if ($digest === null) {
            return;
        }

        $incidents = OutageIncident::withoutGlobalScopes()
            ->where('ticket_digest_id', $digest->id)
            ->get();
        if ($incidents->isEmpty()) {
            return; // belum ada tiket tergabung — tunggu
        }

        $lines = ["🎫 {$incidents->count()} tiket gangguan baru:"];
        $phones = [];
        foreach ($incidents as $incident) {
            $lines[] = "• {$incident->code} · {$this->location->label($incident)}";
            foreach (($incident->ticket_assignees ?? []) as $a) {
                if (($a['phone'] ?? null) !== null) {
                    $phones[$a['phone']] = true;
                }
            }
        }
        $lines[] = 'Reply pesan ini + kode tiket (G####) untuk ambil/selesai.';

        // Mention union teknisi terkait yang jadi peserta grup (sekali).
        $participant = $this->participantPhones($group);
        $mention = array_values(array_filter(array_keys($phones), fn ($p) => in_array($p, $participant, true)));
        if ($mention !== []) {
            $lines[] = 'Teknisi: '.implode(', ', array_map(fn ($p) => '@'.$p, $mention));
        }

        $log = $this->messenger->sendDigestMessage($group, $tenantId, implode("\n", $lines), $mention);
        $digest->forceFill([
            'message_log_id' => $log?->id,
            'sent_at' => now(),
        ])->save();
    }

    /** Daftar nama/mention teknisi tertugas (untuk pesan tolak K3). */
    public function assigneeLabel(OutageIncident $incident): string
    {
        $names = collect($incident->ticket_assignees ?? [])
            ->map(fn ($a) => $a['phone'] ? '@'.$a['phone'] : $a['name'])
            ->all();

        return $names === [] ? 'teknisi wilayah' : implode(' dan ', $names);
    }

    /** Apakah identity termasuk teknisi tertugas (by technician_id / user_id). */
    public function isAssignee(OutageIncident $incident, array $identity): bool
    {
        $tid = $identity['technician_id'] ?? null;
        $uid = $identity['user_id'] ?? null;
        foreach (($incident->ticket_assignees ?? []) as $a) {
            if (($tid !== null && (int) ($a['technician_id'] ?? 0) === (int) $tid)
                || ($uid !== null && ($a['user_id'] ?? null) !== null && (int) $a['user_id'] === (int) $uid)) {
                return true;
            }
        }

        return false;
    }

    /** Semua pesan tiket LAIN (bukan yang pertama) = reply ter-threading. */
    private function sendGroup(OutageIncident $incident, string $text): void
    {
        $group = $this->group($incident);
        if ($group === null) {
            return;
        }
        $this->messenger->sendTicketMessage($incident, $group, $text);
    }

    private function group(OutageIncident $incident): ?WhatsappNotificationGroup
    {
        $group = $this->router->resolveStrict($incident->tenant_id, WhatsappEventType::OutageGroupAlert->value);
        if ($group === null) {
            $this->logEvent($incident, 'system', 'ticket_group_skipped', 'Pesan tiket ke grup dilewati — belum ada route grup gangguan.');
        }

        return $group;
    }

    /**
     * @param  list<array{technician_id:int,user_id:?int,phone:?string,name:string}>  $assignees
     * @return array{0: string, 1: list<string>} [barisTeks, nomorMention]
     */
    private function mentionAssignees(OutageIncident $incident, WhatsappNotificationGroup $group, array $assignees): array
    {
        if ($assignees === []) {
            return ['', []];
        }

        $participantPhones = $this->participantPhones($group);
        $parts = [];
        $phones = [];
        foreach ($assignees as $a) {
            $phone = $a['phone'] ?? null;
            if ($phone !== null && in_array($phone, $participantPhones, true)) {
                $parts[] = '@'.$phone;
                $phones[] = $phone;
            } else {
                $parts[] = $a['name'];
                if ($phone !== null) {
                    $this->logEvent($incident, 'system', 'ticket_mention_skipped', "Teknisi {$a['name']} belum anggota grup — disebut tanpa mention.", ['technician_id' => $a['technician_id']]);
                }
            }
        }

        return [implode(', ', $parts), $phones];
    }

    /** Nomor 62xxx peserta grup (cache 10 menit per grup). */
    private function participantPhones(WhatsappNotificationGroup $group): array
    {
        return Cache::remember(
            "outage:group-participants:{$group->session_key}:".md5($group->jid),
            now()->addMinutes(10),
            function () use ($group) {
                $raw = $this->sessions->groupParticipants($group->session_key, $group->jid);

                return array_values(array_filter(array_map(fn ($p) => $p['phone_number'] ?? null, $raw)));
            },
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
