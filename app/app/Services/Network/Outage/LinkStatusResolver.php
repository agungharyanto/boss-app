<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;

/**
 * v0.10.2 Outage Engine — SATU sumber logika status gabungan (radacct + VLAN 9
 * + hasil self-check). Dipakai BERSAMA oleh LinkStatusEvaluator (outage:evaluate
 * tiap menit, pemicu radacct cepat) DAN OutageVlan9Sweep (outage:vlan9-sweep
 * tiap 5 menit, penentu Down untuk semua pelanggan ber-CRU). Fungsi murni —
 * tanpa I/O, tanpa Auth; mudah diuji.
 *
 * Keputusan Agung: Down = VLAN 9 mati (terkonfirmasi). radacct TIDAK cukup jadi
 * kebenaran PPPoE — ia hanya pemicu cepat. VLAN 9 hidup + radacct down →
 * pppoe_check (menunggu pembacaan modem oleh self-check), BUKAN langsung
 * pppoe_issue.
 */
class LinkStatusResolver
{
    /**
     * Status terminal hasil self-check — "lengket": sweep (yang tak menjalankan
     * self-check) tidak boleh menurunkannya kembali ke pppoe_check selama VLAN 9
     * masih hidup; HANYA self-check (evaluate) yang menggesernya. VLAN 9 down
     * tetap meng-override apa pun.
     */
    private const SELFCHECK_TERMINAL = [
        LinkStatus::OnlineExternal,
        LinkStatus::PppoeIssue,
        LinkStatus::SelfcheckManual,
    ];

    /**
     * Status DASAR dari sinyal radacct + VLAN 9 (sebelum self-check).
     *
     * @param  array{ever_seen: bool, pppoe_up: bool, too_old: bool, vlan9: ?string, prev_status: ?LinkStatus, in_grace: bool}  $s
     *                                                                                                                              vlan9: 'up'|'down'|'unknown'|null (null = tak dicek siklus ini)
     */
    public function classify(array $s): LinkStatus
    {
        $vlan9 = $s['vlan9'] ?? null;

        // 1. VLAN 9 down terkonfirmasi → Down, apa pun kata radacct.
        if ($vlan9 === 'down') {
            return LinkStatus::Down;
        }

        // 2. radacct up → Online (ground truth saat sesi memang hidup).
        if ($s['pppoe_up']) {
            return LinkStatus::Online;
        }

        // 3. VLAN 9 hidup (probe/CR/arp) tapi radacct TIDAK up.
        if ($vlan9 === 'up') {
            $prev = $s['prev_status'] ?? null;
            // Lengket: biarkan status terminal self-check — digeser hanya oleh
            // self-check itu sendiri (evaluate), bukan oleh sweep.
            if ($prev !== null && in_array($prev, self::SELFCHECK_TERMINAL, true)) {
                return $prev;
            }
            if ($s['ever_seen'] && ! $s['too_old']) {
                // Pernah di radacct & belum basi → genuinely perlu verifikasi
                // modem (pelanggan boss-radius yang sesi-nya putus).
                return LinkStatus::PppoeCheck;
            }

            // Tak pernah/terlalu lama di radacct → VLAN 9 hidup = online
            // (pelanggan hidup tapi auth di luar boss-radius / belum terpantau).
            return LinkStatus::OnlineVlan9;
        }

        // 4/5. VLAN 9 unknown (router tak jawab) ATAU tak dicek (null). Jika
        // pelanggan tak pernah di radacct / sudah basi → Unmonitored (jangan
        // cap Suspect pelanggan tak-terpantau yang terseret sweep tanpa CRU).
        if (! $s['ever_seen'] || $s['too_old']) {
            return LinkStatus::Unmonitored;
        }
        // Pernah terpantau tapi VLAN 9 tak bisa dipastikan → Diduga down.
        if ($vlan9 === 'unknown') {
            return LinkStatus::Suspect;
        }
        if ($s['in_grace']) {
            return LinkStatus::Checking;
        }

        return $s['prev_status'] ?? LinkStatus::Suspect;
    }
}
