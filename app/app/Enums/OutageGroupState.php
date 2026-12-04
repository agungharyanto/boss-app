<?php

namespace App\Enums;

/**
 * v0.10.3 — state percakapan grup teknisi untuk satu insiden massal.
 *
 * Alur: None -(alert poll dikirim)-> Asked -(YA+ETA)-> Working
 *   -(T-5 sebelum ETA, poll "sudah selesai?")-> AwaitingDone
 *   -(SELESAI)-> DoneReported -(insiden pulih)-> Resolved
 * Jalur TIDAK: Asked -(TIDAK / 10 menit tanpa jawaban)-> NoAnswer.
 * Insiden pulih dari state apa pun -> Resolved (percakapan ditutup).
 */
enum OutageGroupState: string
{
    case None = 'none';
    case Asked = 'asked';
    case Working = 'working';
    case AwaitingDone = 'awaiting_done';
    case DoneReported = 'done_reported';
    case Resolved = 'resolved';
    case NoAnswer = 'no_answer';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Belum ditanya',
            self::Asked => 'Menunggu jawaban teknisi',
            self::Working => 'Sedang dikerjakan',
            self::AwaitingDone => 'Menunggu konfirmasi selesai',
            self::DoneReported => 'Dilaporkan selesai',
            self::Resolved => 'Percakapan ditutup (pulih)',
            self::NoAnswer => 'Tidak ada jawaban / tidak dikerjakan',
        };
    }

    /** State final: tidak ada pesan percakapan lebih lanjut dikirim. */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Resolved, self::NoAnswer], true);
    }
}
