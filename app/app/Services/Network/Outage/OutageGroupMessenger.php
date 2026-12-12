<?php

namespace App\Services\Network\Outage;

use App\Enums\WhatsappEventType;
use App\Models\OutageIncident;
use App\Models\OutageTicketDigest;
use App\Models\WhatsappMessageLog;
use App\Models\WhatsappNotificationGroup;
use App\Services\Whatsapp\WhatsappGatewayService;
use App\Support\Whatsapp\GroupReplyContext;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.7 — SATU titik untuk semua pesan grup per TIKET/INSIDEN. Otomatis
 * me-reply (quote) ke induk yang tepat:
 *  - pesan TIKET  → reply ke ringkasan (digest) bila tiket tergabung, selain
 *    itu ke pesan tiket pertama (ticket_message_id).
 *  - pesan INSIDEN massal → reply ke pesan detail alert (group_message_id).
 * Induk tidak ada / > 7 hari / belum ter-harvest → kirim TANPA quote (fallback)
 * + catat. Kirim teks itu async (job), jadi id induk dipanen belakangan
 * (harvestPendingParents, dipanggil per menit oleh outage:group-conversation).
 */
class OutageGroupMessenger
{
    private const MAX_PARENT_AGE_DAYS = 7;

    public function __construct(private readonly WhatsappGatewayService $gateway) {}

    /**
     * @param  list<string>  $mentionedPhones
     */
    public function sendTicketMessage(OutageIncident $incident, WhatsappNotificationGroup $group, string $message, array $mentionedPhones = []): ?WhatsappMessageLog
    {
        [$parentId, $parentText] = $this->ticketParent($incident);
        $reply = $this->buildReply($parentId, $parentText, $incident->ticket_opened_at, $mentionedPhones, "tiket {$incident->code}");

        $log = $this->queue($incident, $group, $message, $reply);

        // Pesan tiket PERTAMA (belum ada induk) → ingat log-nya untuk dipanen
        // jadi ticket_message_id saat sudah terkirim.
        if ($parentId === null && $log !== null && $incident->ticket_message_log_id === null && $incident->ticket_digest_id === null) {
            $incident->forceFill(['ticket_message_log_id' => $log->id])->save();
        }

        return $log;
    }

    /**
     * @param  list<string>  $mentionedPhones
     */
    public function sendIncidentMessage(OutageIncident $incident, WhatsappNotificationGroup $group, string $message, array $mentionedPhones = []): ?WhatsappMessageLog
    {
        $parentText = $this->logText($incident->group_message_id);
        $reply = $this->buildReply($incident->group_message_id, $parentText, $incident->group_asked_at, $mentionedPhones, "insiden {$incident->code}");

        return $this->queue($incident, $group, $message, $reply);
    }

    /**
     * v0.10.7 (K4) — pesan RINGKASAN (digest) massal: tidak me-reply apa pun
     * (ia SENDIRI yang jadi induk reply tiket-tiketnya); boleh @mention.
     *
     * @param  list<string>  $mentionedPhones
     */
    public function sendDigestMessage(WhatsappNotificationGroup $group, int $tenantId, string $message, array $mentionedPhones = []): ?WhatsappMessageLog
    {
        $reply = $mentionedPhones === [] ? null : new GroupReplyContext(mentionedPhones: array_values($mentionedPhones));

        return $this->gateway->buildAndQueueForGroup(
            WhatsappEventType::OutageGroupAlert,
            $tenantId,
            $group->jid,
            ['outage_message' => $message],
            $group->session_key,
            null,
            $reply,
        );
    }

    private function queue(OutageIncident $incident, WhatsappNotificationGroup $group, string $message, ?GroupReplyContext $reply): ?WhatsappMessageLog
    {
        return $this->gateway->buildAndQueueForGroup(
            WhatsappEventType::OutageGroupAlert,
            $incident->tenant_id,
            $group->jid,
            ['outage_message' => $message],
            $group->session_key,
            null,
            $reply,
        );
    }

    /** @return array{0: ?string, 1: ?string} [parentGatewayId, parentText] */
    private function ticketParent(OutageIncident $incident): array
    {
        if ($incident->ticket_digest_id !== null) {
            $digest = $incident->ticketDigest;
            if ($digest !== null && $digest->group_message_id) {
                return [$digest->group_message_id, 'Ringkasan tiket gangguan'];
            }
        }
        if ($incident->ticket_message_id) {
            return [$incident->ticket_message_id, $this->logTextForIncidentTicket($incident)];
        }

        return [null, null];
    }

    /**
     * @param  list<string>  $mentions
     */
    private function buildReply(?string $parentId, ?string $parentText, mixed $parentAt, array $mentions, string $label): ?GroupReplyContext
    {
        $quotedId = null;
        if ($parentId !== null && $parentId !== '') {
            $tooOld = $parentAt !== null && $parentAt->lt(now()->subDays(self::MAX_PARENT_AGE_DAYS));
            if ($tooOld) {
                Log::info("OutageGroupMessenger: induk {$label} > 7 hari — kirim tanpa quote (fallback).");
            } else {
                $quotedId = $parentId;
            }
        }

        if ($quotedId === null && $mentions === []) {
            return null; // pesan polos
        }

        return new GroupReplyContext(
            quotedMessageId: $quotedId,
            quotedParticipant: null, // default JID bot (BOSS pengirim induk)
            quotedText: $quotedId !== null ? $this->snippet($parentText) : null,
            mentionedPhones: array_values($mentions),
        );
    }

    /** Panen id induk async: isi ticket_message_id / digest.group_message_id. */
    public function harvestPendingParents(int $tenantId): void
    {
        OutageIncident::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('ticket_message_log_id')
            ->whereNull('ticket_message_id')
            ->chunkById(100, function ($incidents) {
                foreach ($incidents as $incident) {
                    $gid = WhatsappMessageLog::withoutGlobalScopes()->whereKey($incident->ticket_message_log_id)->value('gateway_message_id');
                    if ($gid) {
                        $incident->forceFill(['ticket_message_id' => $gid])->save();
                    }
                }
            });

        OutageTicketDigest::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('message_log_id')
            ->whereNull('group_message_id')
            ->chunkById(100, function ($digests) {
                foreach ($digests as $digest) {
                    $gid = WhatsappMessageLog::withoutGlobalScopes()->whereKey($digest->message_log_id)->value('gateway_message_id');
                    if ($gid) {
                        $digest->forceFill(['group_message_id' => $gid])->save();
                    }
                }
            });
    }

    private function logTextForIncidentTicket(OutageIncident $incident): ?string
    {
        return $incident->ticket_message_log_id !== null
            ? $this->logTextByLogId($incident->ticket_message_log_id)
            : null;
    }

    private function logText(?string $gatewayMessageId): ?string
    {
        if ($gatewayMessageId === null || $gatewayMessageId === '') {
            return null;
        }

        return WhatsappMessageLog::withoutGlobalScopes()
            ->where('gateway_message_id', $gatewayMessageId)
            ->value('rendered_content');
    }

    private function logTextByLogId(int $logId): ?string
    {
        return WhatsappMessageLog::withoutGlobalScopes()->whereKey($logId)->value('rendered_content');
    }

    private function snippet(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = trim($text);

        return mb_strlen($text) > 120 ? mb_substr($text, 0, 120).'…' : $text;
    }
}
