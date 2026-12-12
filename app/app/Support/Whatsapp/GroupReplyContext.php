<?php

namespace App\Support\Whatsapp;

/**
 * v0.10.7 — konteks reply (quote) + @mention untuk SATU pesan grup. Diisi oleh
 * OutageGroupMessenger; diteruskan buildAndQueueForGroup → kolom
 * whatsapp_message_logs → SendWhatsappGroupMessageJob → gateway. Semua opsional;
 * kosong = pesan grup polos (perilaku lama).
 */
class GroupReplyContext
{
    /**
     * @param  list<string>  $mentionedPhones  nomor 62xxx (teks sudah memuat "@62xxx")
     */
    public function __construct(
        public readonly ?string $quotedMessageId = null,
        public readonly ?string $quotedParticipant = null,
        public readonly ?string $quotedText = null,
        public readonly array $mentionedPhones = [],
    ) {}

    public function isEmpty(): bool
    {
        return ($this->quotedMessageId === null || $this->quotedMessageId === '')
            && $this->mentionedPhones === [];
    }
}
