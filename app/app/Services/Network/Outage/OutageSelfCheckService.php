<?php

namespace App\Services\Network\Outage;

use App\Enums\LinkStatus;
use App\Models\CpeDevice;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageSelfcheckAction;
use App\Models\OutageSetting;
use App\Models\Subscription;
use App\Services\Network\RadiusCredentialService;
use App\Support\RadiusUsernameResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * v0.10.2 Outage Engine — self-check PPPoE. Untuk pelanggan pppoe_check/
 * pppoe_issue: VERIFIKASI segar lewat connection request (baca WAN PPPoE
 * internet modem), lalu klasifikasi + tangga perbaikan.
 *
 * Mode (OutageSetting::selfcheck_mode):
 *  - off       tak dipanggil (di-gate pemanggil).
 *  - simulasi  verifikasi (baca) tetap jalan; perbaikan HANYA dicatat "akan …"
 *              — NOL setParameterValues/recreate ke perangkat.
 *  - otomatis  perbaikan benar-benar dieksekusi (semua guard harus lolos).
 *
 * Verifikasi:
 *  - Connected + IP valid → online_external (auth di luar boss-radius).
 *  - CR 202/gagal → pppoe_check, coba lagi (maks 3) → selfcheck_manual.
 *  - Tidak tersambung → pppoe_issue (terverifikasi) → tangga perbaikan.
 *
 * Tangga perbaikan: (a) WAN hilang/nonaktif → buat ulang (CT-COM); (b) lainnya →
 * tempel ulang kredensial. TANPA reboot otomatis. Verifikasi ulang setelah
 * verify_after_minutes: radacct up ATAU modem Connected+IP → sukses (online);
 * gagal → selfcheck_manual.
 *
 * Guard kelayakan (gagal → selfcheck_manual, berlaku simulasi & otomatis):
 * terverifikasi tidak tersambung; radcheck lengkap; auth lewat boss-radius
 * (bukan x86/MixRadius); vendor jalur dikenal; tak tercakup insiden massal;
 * bukan pelanggan dikecualikan. Guard laju (cooldown 6 jam, maks N/jam) — HANYA
 * di mode otomatis (menggerbang tulis nyata); gagal → ditunda (bukan manual).
 */
class OutageSelfCheckService
{
    public function __construct(
        private readonly OutageWanWriter $writer,
        private readonly RadiusCredentialService $radius,
    ) {}

    /**
     * @param  array<string, mixed>  $ctx  prev state + flags dari evaluator:
     *                                     prev (CustomerLinkState|null), pppoe_up (bool),
     *                                     in_mass_incident (bool)
     * @return array<string, mixed> field updates untuk CustomerLinkState + 'cr_used'
     */
    public function process(
        int $tenantId,
        Subscription $sub,
        Customer $customer,
        CpeDevice $cpe,
        array $ctx,
        OutageSetting $setting,
        ?int $performedBy = null,
    ): array {
        $mode = $this->mode($setting);
        $prev = $ctx['prev'] ?? null;
        $pppoeUp = (bool) ($ctx['pppoe_up'] ?? false);
        $inMass = (bool) ($ctx['in_mass_incident'] ?? false);
        $verifyAfter = max(1, (int) $setting->selfcheck_verify_after_minutes);
        $crTimeout = max(1, (int) $setting->cr_timeout_seconds);

        $prevState = $prev?->selfcheck_state;
        $attempts = (int) ($prev?->selfcheck_attempts ?? 0);
        $lastAttempt = $prev?->selfcheck_last_attempt_at;

        $cred = $this->radius->lookupForCustomer($customer);
        $radcheckUser = $cred['username'] ?? null;

        // --- Tahap: verifikasi ulang pasca-perbaikan ---
        if ($prevState === 'repaired_pending_verify') {
            if ($lastAttempt !== null && now()->lt($lastAttempt->copy()->addMinutes($verifyAfter))) {
                // Belum waktunya — pertahankan (tanpa CR).
                return ['cr_used' => 0, 'status' => LinkStatus::PppoeIssue, 'selfcheck_state' => 'repaired_pending_verify'];
            }

            return $this->reverify($tenantId, $sub, $customer, $cpe, $pppoeUp, $crTimeout, $radcheckUser, $performedBy);
        }

        // --- VERIFIKASI (baca modem via CR) ---
        $read = $this->writer->readWanPppoe($cpe, $crTimeout, $radcheckUser);
        $modem = $this->modemStatus($read);

        if (! ($read['verified'] ?? false)) {
            // v0.10.2.1 (LANGKAH 3 histeresis): CR 202/gagal = TAK ADA info baru.
            // Hitung 202 BERURUTAN (di-reset oleh CR 200 di cabang bawah). Hanya
            // setelah 3× 202 berurutan → selfcheck_manual. Di bawah 3,
            // PERTAHANKAN status sebelumnya (jangan pindah grup) — cegah osilasi
            // pppoe_issue↔selfcheck_manual (kasus Dita).
            $attempts++;
            if ($attempts >= 3) {
                $this->record($tenantId, $sub, $customer, $cpe, $mode, 'verify', 'failed',
                    'Tidak bisa diverifikasi (connection request 202/gagal 3× berurutan).', $modem, null, $performedBy);

                return ['cr_used' => 1, 'status' => LinkStatus::SelfcheckManual, 'selfcheck_state' => 'unverifiable',
                    'selfcheck_attempts' => $attempts, 'selfcheck_last_attempt_at' => now(), 'pppoe_source' => 'unknown'];
            }

            $keep = in_array($prev?->status, [LinkStatus::PppoeIssue, LinkStatus::OnlineExternal, LinkStatus::SelfcheckManual, LinkStatus::PppoeCheck], true)
                ? $prev->status
                : LinkStatus::PppoeCheck;

            return ['cr_used' => 1, 'status' => $keep, 'selfcheck_state' => 'verify_failed',
                'selfcheck_attempts' => $attempts, 'selfcheck_last_attempt_at' => now()];
        }

        // Fresh (CR 200).
        if (($read['connected'] ?? false) && ($read['has_ip'] ?? false)) {
            $this->record($tenantId, $sub, $customer, $cpe, $mode, 'verify', 'success',
                'Modem melapor PPPoE Connected + IP — online di luar boss-radius.', $modem, null, $performedBy);

            return ['cr_used' => 1, 'status' => LinkStatus::OnlineExternal, 'pppoe_source' => 'external',
                'pppoe_verified_at' => now(), 'pppoe_modem_status' => $modem,
                'selfcheck_state' => null, 'selfcheck_attempts' => 0, 'selfcheck_last_attempt_at' => now()];
        }

        // Terverifikasi TIDAK tersambung → pppoe_issue (verified) → tangga.
        // CR 200 me-RESET hitungan 202 berurutan (selfcheck_attempts=0) +
        // menandai percobaan (selfcheck_last_attempt_at) untuk throttle evaluator.
        $base = ['cr_used' => 1, 'status' => LinkStatus::PppoeIssue, 'pppoe_source' => 'unknown',
            'pppoe_verified_at' => now(), 'pppoe_modem_status' => $modem,
            'selfcheck_attempts' => 0, 'selfcheck_last_attempt_at' => now()];

        // Guard kelayakan.
        $step = (! ($read['wan_present'] ?? false) || ($read['enable'] ?? null) === false)
            ? 'recreate_wan'
            : 'repush_credentials';

        $reason = $this->eligibilityGuard($customer, $cred, $prev, $inMass, $step, $cpe);
        if ($reason !== null) {
            $this->record($tenantId, $sub, $customer, $cpe, $mode, $step, 'skipped', $reason, $modem, null, $performedBy);

            return array_merge($base, ['status' => LinkStatus::SelfcheckManual, 'selfcheck_state' => 'manual']);
        }

        // Mode simulasi → hanya catat "akan …", NOL tulis.
        if ($mode === 'simulasi') {
            $this->record($tenantId, $sub, $customer, $cpe, 'simulasi', $step, 'simulated',
                'Akan '.($step === 'recreate_wan' ? 'buat ulang WAN' : 'tempel ulang kredensial PPPoE').' (mode simulasi — tidak dieksekusi).',
                $modem, null, $performedBy);

            return $base + ['selfcheck_state' => 'simulated'];
        }

        // Mode otomatis → guard laju (cooldown + batas/jam) menggerbang tulis.
        $rate = $this->rateGuard($tenantId, $cpe, $setting);
        if ($rate !== null) {
            $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', $step, 'skipped', $rate, $modem, null, $performedBy);

            return $base + ['selfcheck_state' => 'rate_limited'];
        }

        // Eksekusi perbaikan.
        return $this->repair($tenantId, $sub, $customer, $cpe, $step, $read, $cred, $base, $modem, $performedBy);
    }

    /**
     * Aksi MANUAL admin (tombol di UI) — tulis langsung ke modem dengan
     * performed_by terisi. Melewati gate mode (admin sadar menekan), tetap
     * memakai radcheck untuk kredensial. CT-COM saja untuk recreate.
     *
     * @return array{ok: bool, message: string}
     */
    public function manualRepair(string $step, int $tenantId, Subscription $sub, Customer $customer, CpeDevice $cpe, int $performedBy): array
    {
        $cred = $this->radius->lookupForCustomer($customer);

        try {
            if ($step === 'repush_credentials') {
                if (empty($cred['username']) || empty($cred['password'])) {
                    $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'skipped', 'radcheck tidak lengkap.', null, null, $performedBy);

                    return ['ok' => false, 'message' => 'radcheck tidak lengkap — tidak bisa tempel ulang.'];
                }
                $read = $this->writer->readWanPppoe($cpe, 10, $cred['username']);
                if (empty($read['path'])) {
                    $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'skipped', 'WAN PPPoE internet tidak ditemukan di tree.', $this->modemStatus($read), null, $performedBy);

                    return ['ok' => false, 'message' => 'WAN PPPoE internet tidak ditemukan — coba Buat ulang WAN.'];
                }
                $res = $this->writer->repushCredentials($cpe, (string) $read['path'], (string) $cred['username'], (string) $cred['password']);
                $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'success', 'Kredensial PPPoE ditempel ulang (manual).', $this->modemStatus($read), $res['task_id'] ?? null, $performedBy);
                $this->logCpeAction($cpe, $step, $res['task_id'] ?? null, $performedBy);

                return ['ok' => true, 'message' => 'Kredensial PPPoE ditempel ulang — menunggu modem Inform.'];
            }

            if ($step === 'recreate_wan') {
                if (! $this->isCtcomDataModel($cpe)) {
                    $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'skipped', 'Buat ulang WAN hanya CT-COM.', null, null, $performedBy);

                    return ['ok' => false, 'message' => 'Buat ulang WAN hanya didukung untuk perangkat CT-COM.'];
                }
                $res = $this->writer->recreateWanCtcom($cpe, $performedBy);
                $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'success', 'WAN PPPoE dibuat ulang (manual).', null, $res['task_id'] ?? null, $performedBy);
                $this->logCpeAction($cpe, $step, $res['task_id'] ?? null, $performedBy);

                return ['ok' => true, 'message' => 'WAN PPPoE dibuat ulang — menunggu modem Inform.'];
            }
        } catch (\Throwable $e) {
            Log::warning('OutageSelfCheck manualRepair gagal: '.$e->getMessage());
            $this->record($tenantId, $sub, $customer, $cpe, 'manual', $step, 'failed', 'Gagal: '.$e->getMessage(), null, null, $performedBy);

            return ['ok' => false, 'message' => 'Gagal mengirim perintah: '.$e->getMessage()];
        }

        return ['ok' => false, 'message' => 'Langkah tidak dikenal.'];
    }

    /** @return array<string, mixed> */
    private function repair(int $tenantId, Subscription $sub, Customer $customer, CpeDevice $cpe, string $step, array $read, ?array $cred, array $base, array $modem, ?int $performedBy): array
    {
        try {
            if ($step === 'recreate_wan') {
                $res = $this->writer->recreateWanCtcom($cpe, $performedBy);
                $taskId = $res['task_id'] ?? null;
            } else {
                $res = $this->writer->repushCredentials($cpe, (string) $read['path'], (string) $cred['username'], (string) $cred['password']);
                $taskId = $res['task_id'] ?? null;
            }
        } catch (\Throwable $e) {
            Log::warning('OutageSelfCheck repair gagal dev='.$cpe->genieacs_device_id.' step='.$step.': '.$e->getMessage());
            $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', $step, 'failed',
                'Gagal mengirim perintah: '.$e->getMessage(), $modem, null, $performedBy);

            return array_merge($base, ['status' => LinkStatus::SelfcheckManual, 'selfcheck_state' => 'manual']);
        }

        $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', $step, 'success',
            $step === 'recreate_wan' ? 'WAN PPPoE dibuat ulang (menunggu verifikasi).' : 'Kredensial PPPoE ditempel ulang (menunggu verifikasi).',
            $modem, $taskId, $performedBy);
        $this->logCpeAction($cpe, $step, $taskId, $performedBy);

        return array_merge($base, ['selfcheck_state' => 'repaired_pending_verify', 'selfcheck_last_attempt_at' => now(),
            'selfcheck_attempts' => 1]);
    }

    /** @return array<string, mixed> */
    private function reverify(int $tenantId, Subscription $sub, Customer $customer, CpeDevice $cpe, bool $pppoeUp, int $crTimeout, ?string $radcheckUser, ?int $performedBy): array
    {
        if ($pppoeUp) {
            $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', 'verify', 'success',
                'Pasca-perbaikan: radacct kembali up.', null, null, $performedBy);

            return ['cr_used' => 0, 'status' => LinkStatus::Online, 'pppoe_source' => 'radacct',
                'selfcheck_state' => null, 'selfcheck_attempts' => 0, 'pppoe_verified_at' => now(),
                'selfcheck_last_attempt_at' => now()];
        }

        $read = $this->writer->readWanPppoe($cpe, $crTimeout, $radcheckUser);
        $modem = $this->modemStatus($read);
        if (($read['verified'] ?? false) && ($read['connected'] ?? false) && ($read['has_ip'] ?? false)) {
            $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', 'verify', 'success',
                'Pasca-perbaikan: modem Connected + IP.', $modem, null, $performedBy);

            return ['cr_used' => 1, 'status' => LinkStatus::OnlineExternal, 'pppoe_source' => 'external',
                'pppoe_verified_at' => now(), 'pppoe_modem_status' => $modem,
                'selfcheck_state' => null, 'selfcheck_attempts' => 0, 'selfcheck_last_attempt_at' => now()];
        }

        $this->record($tenantId, $sub, $customer, $cpe, 'otomatis', 'verify', 'failed',
            'Pasca-perbaikan masih tidak tersambung — perlu tindakan manual.', $modem, null, $performedBy);

        return ['cr_used' => 1, 'status' => LinkStatus::SelfcheckManual, 'selfcheck_state' => 'manual',
            'pppoe_modem_status' => $modem, 'selfcheck_last_attempt_at' => now()];
    }

    /**
     * Guard kelayakan (bukan laju). null = lolos; selain itu alasan → manual.
     */
    private function eligibilityGuard(Customer $customer, ?array $cred, ?CustomerLinkState $prev, bool $inMass, string $step, CpeDevice $cpe): ?string
    {
        $excluded = (array) config('services.outage.selfcheck_excluded_customers', [571, 572, 573, 34]);
        if (in_array($customer->id, array_map('intval', $excluded), true)) {
            return 'Pelanggan dikecualikan dari self-check.';
        }
        if ($cred === null || empty($cred['username']) || empty($cred['password'])) {
            return 'radcheck tidak lengkap (username/password kosong) — perlu manual.';
        }
        if (! $this->authViaBossRadius($customer, $prev)) {
            return 'Auth di luar boss-radius (x86/MixRadius) — password BOSS mungkin berbeda; perlu manual.';
        }
        if (! $this->isCtcomDataModel($cpe)) {
            return 'Vendor/data-model tidak dikenal jalur self-check — perlu manual.';
        }
        if ($step === 'recreate_wan' && ! $this->isCtcomDataModel($cpe)) {
            return 'Buat ulang WAN hanya didukung CT-COM — perlu manual.';
        }
        if ($inMass) {
            return 'Tercakup insiden massal terbuka — tunggu penanganan area.';
        }

        return null;
    }

    /** Guard laju (mode otomatis). null = lolos; selain itu alasan → ditunda. */
    private function rateGuard(int $tenantId, CpeDevice $cpe, OutageSetting $setting): ?string
    {
        $cooldownHours = max(1, (int) $setting->selfcheck_cooldown_hours);
        $maxPerHour = max(1, (int) $setting->selfcheck_max_per_hour);

        // Cooldown + maks 1 percobaan otomatis per perangkat per cooldown.
        $recentDevice = OutageSelfcheckAction::query()
            ->where('cpe_device_id', $cpe->id)
            ->where('mode', 'otomatis')
            ->whereIn('step', ['recreate_wan', 'repush_credentials'])
            ->where('created_at', '>=', now()->subHours($cooldownHours))
            ->exists();
        if ($recentDevice) {
            return "Cooldown {$cooldownHours} jam — perangkat baru saja di-self-check otomatis.";
        }

        $perHour = OutageSelfcheckAction::query()
            ->where('tenant_id', $tenantId)
            ->where('mode', 'otomatis')
            ->whereIn('step', ['recreate_wan', 'repush_credentials'])
            ->where('created_at', '>=', now()->subHour())
            ->count();
        if ($perHour >= $maxPerHour) {
            return "Batas {$maxPerHour} self-check otomatis per jam tercapai.";
        }

        return null;
    }

    /**
     * Auth lewat boss-radius: sesi radacct terakhir di ro-hotspot (nas_ip
     * terdaftar) ATAU radpostauth Access-Accept ≤ 30 hari. x86/MixRadius → false.
     */
    private function authViaBossRadius(Customer $customer, ?CustomerLinkState $prev): bool
    {
        $bossNas = array_map('strval', (array) config('services.outage.boss_radius_nas_ips', ['172.23.195.6']));
        if ($prev !== null && $prev->nas_ip !== null && in_array((string) $prev->nas_ip, $bossNas, true)) {
            return true;
        }

        $usernames = RadiusUsernameResolver::candidatesFor($customer);
        if ($usernames === []) {
            return false;
        }
        try {
            return DB::connection('radius')
                ->table('radpostauth')
                ->whereIn('username', $usernames)
                ->where('reply', 'Access-Accept')
                ->where('authdate', '>=', now()->subDays(30))
                ->exists();
        } catch (\Throwable $e) {
            Log::warning('OutageSelfCheck authViaBossRadius query gagal: '.$e->getMessage());

            return false;
        }
    }

    /**
     * Data-model CT-COM (jalur repush/recreate dikenal) — deteksi dari prefix
     * serial (ZICG/CMDC/CIOT/RTEG/MONU/GPON, dsb.) atau manufacturer. Fleet
     * pppoe_issue 100% CT-COM (investigasi LANGKAH 0).
     */
    private function isCtcomDataModel(CpeDevice $cpe): bool
    {
        $known = array_map('strtoupper', (array) config('services.outage.selfcheck_ctcom_prefixes', [
            'ZICG', 'CMDC', 'CIOT', 'RTEG', 'MONU', 'ZTEG', 'GGCL', 'A4F33B', 'F86CE1', 'CMDCA',
        ]));
        $serial = strtoupper((string) ($cpe->serial_number ?? ''));
        $mfr = strtoupper((string) ($cpe->manufacturer ?? ''));
        foreach ($known as $p) {
            if ($p !== '' && (str_starts_with($serial, $p) || str_starts_with($mfr, $p))) {
                return true;
            }
        }
        // Juga terima kalau device_id GenieACS mengandung penanda CT-COM umum.
        $dev = strtoupper((string) ($cpe->genieacs_device_id ?? ''));
        foreach (['ZICG', 'CMDC', 'CIOT', 'RTEG', 'MONU'] as $p) {
            if (str_contains($dev, $p)) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<string, mixed>  $read  @return array<string, mixed> */
    private function modemStatus(array $read): array
    {
        return [
            'connection_status' => $read['status'] ?? null,
            'external_ip' => $read['external_ip'] ?? null,
            'enable' => $read['enable'] ?? null,
            'uptime' => $read['uptime'] ?? null,
            'last_error' => $read['last_error'] ?? null,
            'wan_present' => $read['wan_present'] ?? null,
            'path' => $read['path'] ?? null,
            'instance' => $read['instance'] ?? null,
            'verified' => $read['verified'] ?? false,
        ];
    }

    private function mode(OutageSetting $setting): string
    {
        return in_array($setting->selfcheck_mode, ['off', 'simulasi', 'otomatis'], true)
            ? $setting->selfcheck_mode
            : 'simulasi';
    }

    private function record(int $tenantId, Subscription $sub, Customer $customer, CpeDevice $cpe, string $mode, string $step, string $result, ?string $reason, ?array $verification, ?string $taskId, ?int $performedBy): void
    {
        OutageSelfcheckAction::create([
            'tenant_id' => $tenantId,
            'customer_id' => $customer->id,
            'subscription_id' => $sub->id,
            'cpe_device_id' => $cpe->id,
            'mode' => $mode,
            'step' => $step,
            'result' => $result,
            'reason' => $reason,
            'verification' => $verification,
            'genieacs_task_id' => $taskId,
            'performed_by' => $performedBy,
        ]);
    }

    /** Baris cpe_action_logs untuk tulis nyata (parameters.triggered_by=outage_selfcheck). */
    private function logCpeAction(CpeDevice $cpe, string $step, ?string $taskId, ?int $performedBy): void
    {
        try {
            DB::table('cpe_action_logs')->insert([
                'cpe_device_id' => $cpe->id,
                'tenant_id' => $cpe->tenant_id,
                'reseller_id' => $cpe->reseller_id ?? null,
                'performed_by' => $performedBy,
                'action_type' => 'outage_selfcheck_'.$step,
                'parameters' => json_encode(['triggered_by' => 'outage_selfcheck', 'step' => $step]),
                'genieacs_task_id' => $taskId,
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('OutageSelfCheck logCpeAction gagal: '.$e->getMessage());
        }
    }
}
