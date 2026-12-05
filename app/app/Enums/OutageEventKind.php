<?php

namespace App\Enums;

/**
 * v0.10.1 Outage Engine — jenis kejadian di timeline insiden
 * (outage_incident_events.kind). Disimpan sebagai string; enum ini untuk
 * keamanan tipe + label tampilan.
 */
enum OutageEventKind: string
{
    case Opened = 'opened';
    case CustomerDown = 'customer_down';
    case CustomerRecovered = 'customer_recovered';
    case Vlan9Check = 'vlan9_check';
    case Escalated = 'escalated';
    case Note = 'note';
    case Resolved = 'resolved';

    // v0.10.3 — percakapan grup teknisi + penutupan aturan NAS baru.
    case ClosedNasRule = 'closed_nas_rule';
    case GroupAlert = 'group_alert';
    case GroupSent = 'group_sent';
    case GroupNoAnswer = 'group_no_answer';
    case GroupPreEta = 'group_pre_eta';
    case GroupOverdue = 'group_overdue';
    case GroupStillDown = 'group_still_down';
    case GroupRecovered = 'group_recovered';
    case GroupAnswerYa = 'group_answer_ya';
    case GroupAnswerTidak = 'group_answer_tidak';
    case GroupAnswerSelesai = 'group_answer_selesai';
    case GroupAnswerBelum = 'group_answer_belum';
    case GroupAnswerIgnored = 'group_answer_ignored';

    public function label(): string
    {
        return match ($this) {
            self::Opened => 'Insiden dibuka',
            self::CustomerDown => 'Pelanggan down',
            self::CustomerRecovered => 'Pelanggan pulih',
            self::Vlan9Check => 'Cek VLAN 9',
            self::Escalated => 'Eskalasi',
            self::Note => 'Catatan',
            self::Resolved => 'Insiden selesai',
            self::ClosedNasRule => 'Ditutup (aturan NAS)',
            self::GroupAlert => 'Alert grup dikirim',
            self::GroupSent => 'Pesan grup terkirim',
            self::GroupNoAnswer => 'Grup: tidak ada jawaban',
            self::GroupPreEta => 'Grup: pengingat sebelum ETA',
            self::GroupOverdue => 'Grup: ETA terlewat',
            self::GroupStillDown => 'Grup: masih ada yang down',
            self::GroupRecovered => 'Grup: insiden pulih',
            self::GroupAnswerYa => 'Teknisi: YA (dikerjakan)',
            self::GroupAnswerTidak => 'Teknisi: TIDAK',
            self::GroupAnswerSelesai => 'Teknisi: SELESAI',
            self::GroupAnswerBelum => 'Teknisi: BELUM (perpanjang)',
            self::GroupAnswerIgnored => 'Jawaban diabaikan (sudah ditutup)',
        };
    }
}
