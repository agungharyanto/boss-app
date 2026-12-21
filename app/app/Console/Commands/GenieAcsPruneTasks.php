<?php

namespace App\Console\Commands;

use App\Models\CpeDevice;
use App\Services\Network\GenieAcsClientService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * v0.29.1 — pembersihan & retensi task GenieACS lewat NBI (BUKAN deleteMany
 * Mongo langsung). Audit 2026-12-19 menemukan ±173k task getParameterValues
 * basi menumpuk di modem offline (sebelum net-nol v0.10.2).
 *
 * Default DRY-RUN — eksekusi nyata WAJIB --execute. Menghapus task yang
 * `timestamp`-nya lebih tua dari --older-than-days, dan fault PASANGAN
 * (channel `task_<taskId>`) ikut dihapus.
 *
 * v0.29.2 — retensi fault channel NON-task (default / boss-* / dll.) yang
 * `timestamp`-nya lebih tua dari N hari (config
 * services.genieacs.fault_retention_days, default 14) lewat NBI DELETE /faults,
 * HANYA bila saklar services.genieacs.fault_retention_enabled = ON (default
 * OFF). Fault yang masih berulang punya timestamp segar (GenieACS
 * memperbaruinya tiap re-fault) → otomatis dikecualikan oleh ambang umur.
 * Fault `task_*` TIDAK terpengaruh saklar ini (tetap jalur pasangan/yatim).
 *
 * Idempoten/aman diulang: loop query-lalu-hapus (task) sampai habis;
 * fault task_* dibersihkan bila taskId-nya bukan task yang DIPERTAHANKAN
 * (timestamp >= batas) — menutup juga fault task_* yatim.
 */
class GenieAcsPruneTasks extends Command
{
    protected $signature = 'genieacs:prune-tasks {--older-than-days=7 : Hapus task lebih tua dari N hari} {--fault-older-than-days= : (v0.29.2) Ambang umur fault channel NON-task; default services.genieacs.fault_retention_days} {--dry-run : Hanya laporkan, jangan hapus} {--execute : Eksekusi penghapusan nyata (wajib untuk menghapus)}';

    protected $description = 'Pembersihan & retensi task GenieACS (+ fault task_* pasangan + retensi fault NON-task bila saklar config ON) lewat NBI. Default dry-run.';

    private const PAGE = 200;

    private const FAULT_PAGE = 1000;

    /** Nama task GenieACS standar yang dihitung di dry-run. */
    private const KNOWN_TASK_NAMES = [
        'getParameterValues', 'refreshObject', 'setParameterValues',
        'setParameterAttributes', 'getParameterNames', 'addObject',
        'deleteObject', 'reboot', 'factoryReset', 'download',
    ];

    /** Task yang DIANGGAP probe otomatis (tidak perlu di-list satu-satu). */
    private const PROBE_TASK_NAMES = ['getParameterValues', 'refreshObject'];

    public function handle(GenieAcsClientService $genie): int
    {
        $days = max(0, (int) $this->option('older-than-days'));
        // Default dry-run; --execute mengaktifkan penghapusan. --dry-run
        // (bila diberikan eksplisit) selalu menang demi keamanan.
        $execute = (bool) $this->option('execute') && ! (bool) $this->option('dry-run');

        $cutoff = now()->subDays($days);
        $cutoffIso = $cutoff->toIso8601ZuluString('milliseconds');
        $olderQuery = ['timestamp' => ['$lt' => $cutoffIso]];

        // v0.29.2 — retensi fault NON-task: ambang umur + saklar config.
        $faultRetentionEnabled = (bool) config('services.genieacs.fault_retention_enabled', false);
        $faultDays = $this->option('fault-older-than-days') !== null
            ? max(0, (int) $this->option('fault-older-than-days'))
            : max(0, (int) config('services.genieacs.fault_retention_days', 14));
        $faultCutoffIso = now()->subDays($faultDays)->toIso8601ZuluString('milliseconds');

        $this->info(sprintf('genieacs:prune-tasks — ambang %d hari (sebelum %s) — mode: %s',
            $days, $cutoffIso, $execute ? 'EKSEKUSI' : 'DRY-RUN'));

        // --- Ringkasan per nama task (header total, tanpa tarik dokumen) ---
        $grand = $genie->countTasks($olderQuery);
        $this->line("Total task akan dihapus: {$grand}");
        foreach (self::KNOWN_TASK_NAMES as $name) {
            $n = $genie->countTasks($olderQuery + ['name' => $name]);
            if ($n > 0) {
                $this->line(sprintf('  %-22s %d', $name, $n));
            }
        }

        $taskFaults = $genie->countFaults(['channel' => ['$regex' => '^task_']]);
        $this->line("Fault channel task_* saat ini: {$taskFaults} (pasangan task yang dihapus / yatim akan ikut dibersihkan)");

        // --- v0.29.2: retensi fault channel NON-task ---
        $nonTaskFaults = $this->collectNonTaskFaultsOlderThan($genie, $faultCutoffIso);
        $this->line(sprintf(
            'Fault channel NON-task > %d hari (sebelum %s): %d — saklar retensi: %s',
            $faultDays,
            $faultCutoffIso,
            count($nonTaskFaults),
            $faultRetentionEnabled ? 'ON' : 'OFF (tidak akan dihapus)'
        ));
        foreach ($this->countByChannel($nonTaskFaults) as $ch => $n) {
            $this->line(sprintf('  %-26s %d', $ch, $n));
        }

        // --- Daftar task NON-probe yang ikut terhapus (mis. setParameterValues) ---
        $nonProbe = $genie->getTasks(
            $olderQuery + ['name' => ['$nin' => self::PROBE_TASK_NAMES]],
            ['_id', 'name', 'device', 'timestamp'],
            100,
        );
        if ($nonProbe !== []) {
            $this->warn('Task NON-probe yang ikut terhapus:');
            foreach ($nonProbe as $t) {
                $cust = $this->customerLabel($t['device'] ?? null);
                $this->line(sprintf('  %s | %s | %s | %s', $t['timestamp'] ?? '?', $t['name'] ?? '?', $t['device'] ?? '?', $cust));
            }
        } else {
            $this->line('Task NON-probe yang ikut terhapus: tidak ada.');
        }

        if (! $execute) {
            $this->info('DRY-RUN selesai — tidak ada yang dihapus. Tambah --execute untuk menghapus.');

            return self::SUCCESS;
        }

        // --- EKSEKUSI ---
        // 1) taskId yang DIPERTAHANKAN (timestamp >= batas) → fault-nya aman.
        $keep = $this->collectKeepTaskIds($genie, $cutoffIso);
        $this->line('Task dipertahankan (>= batas): '.count($keep));

        // 2) Hapus fault task_* yang taskId-nya BUKAN task dipertahankan
        //    (pasangan task yang akan dihapus + fault yatim).
        $faultsDeleted = $this->pruneTaskFaults($genie, $keep);
        $this->line("Fault task_* dihapus: {$faultsDeleted}");

        // 3) Hapus task lama (query-lalu-hapus sampai habis).
        $tally = $this->pruneTasks($genie, $olderQuery);

        $this->info('Ringkasan penghapusan task:');
        $totalDel = 0;
        foreach ($tally as $name => $n) {
            $this->line(sprintf('  %-22s %d', $name, $n));
            $totalDel += $n;
        }
        $this->info("Total task dihapus: {$totalDel} | fault task_* dihapus: {$faultsDeleted}");
        Log::info('genieacs:prune-tasks selesai', ['tasks_deleted' => $totalDel, 'faults_deleted' => $faultsDeleted, 'older_than_days' => $days]);

        // 4) v0.29.2 — hapus fault channel NON-task HANYA bila saklar config ON.
        if ($faultRetentionEnabled) {
            $nonTaskDeleted = $this->pruneNonTaskFaults($genie, $nonTaskFaults);
            $this->info("Fault NON-task dihapus: {$nonTaskDeleted} (ambang {$faultDays} hari)");
            Log::info('genieacs:prune-tasks retensi fault non-task', ['deleted' => $nonTaskDeleted, 'older_than_days' => $faultDays]);
        } else {
            $this->warn('Retensi fault NON-task DILEWATI — saklar services.genieacs.fault_retention_enabled = OFF.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, true> taskId yang timestamp-nya >= batas
     */
    private function collectKeepTaskIds(GenieAcsClientService $genie, string $cutoffIso): array
    {
        $keep = [];
        $skip = 0;
        while (true) {
            $page = $genie->getTasks(['timestamp' => ['$gte' => $cutoffIso]], ['_id'], self::FAULT_PAGE, $skip);
            if ($page === []) {
                break;
            }
            foreach ($page as $t) {
                if (isset($t['_id'])) {
                    $keep[(string) $t['_id']] = true;
                }
            }
            if (count($page) < self::FAULT_PAGE) {
                break;
            }
            $skip += self::FAULT_PAGE;
        }

        return $keep;
    }

    /**
     * Fetch SEMUA fault task_* dulu (read-only, paging skip — belum ada yang
     * dihapus), baru hapus yang taskId-nya bukan task dipertahankan.
     *
     * @param  array<string, true>  $keep
     */
    private function pruneTaskFaults(GenieAcsClientService $genie, array $keep): int
    {
        $all = [];
        $skip = 0;
        while (true) {
            $page = $genie->getFaults(['channel' => ['$regex' => '^task_']], ['_id', 'channel'], self::FAULT_PAGE, $skip);
            if ($page === []) {
                break;
            }
            foreach ($page as $f) {
                $all[] = $f;
            }
            if (count($page) < self::FAULT_PAGE) {
                break;
            }
            $skip += self::FAULT_PAGE;
        }

        $deleted = 0;
        foreach ($all as $f) {
            $channel = (string) ($f['channel'] ?? '');
            $taskId = str_starts_with($channel, 'task_') ? substr($channel, 5) : '';
            // Pertahankan fault milik task yang DIPERTAHANKAN (timestamp >= batas).
            if ($taskId !== '' && isset($keep[$taskId])) {
                continue;
            }
            if (isset($f['_id']) && $genie->deleteFault((string) $f['_id'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * @param  array<string, mixed>  $olderQuery
     * @return array<string, int> tally per nama task
     */
    private function pruneTasks(GenieAcsClientService $genie, array $olderQuery): array
    {
        $tally = [];
        $batch = 0;
        while (true) {
            $start = microtime(true);
            $page = $genie->getTasks($olderQuery, ['_id', 'name'], self::PAGE, 0);
            if ($page === []) {
                break;
            }
            $deletedThisPass = 0;
            foreach ($page as $t) {
                if (! isset($t['_id'])) {
                    continue;
                }
                $genie->deleteTask((string) $t['_id']);
                $name = (string) ($t['name'] ?? 'unknown');
                $tally[$name] = ($tally[$name] ?? 0) + 1;
                $deletedThisPass++;
            }
            $batch++;
            if ($deletedThisPass === 0) {
                // Tidak ada yang terhapus padahal query masih match → stop
                // (hindari loop tak berujung bila NBI menolak delete).
                Log::warning('genieacs:prune-tasks: batch tidak menghapus apa pun, berhenti', ['batch' => $batch]);
                break;
            }
            if ($batch % 10 === 0) {
                $this->line(sprintf('  ...batch %d (dihapus sejauh ini: %d)', $batch, array_sum($tally)));
            }
            // Throttle ~target ≤50/detik: padkan tiap batch 200 ke ≥4 detik.
            $elapsed = microtime(true) - $start;
            $pad = 4.0 - $elapsed;
            if ($pad > 0) {
                Sleep::for((int) ($pad * 1000))->milliseconds();
            }
        }

        return $tally;
    }

    /**
     * v0.29.2 — fetch SEMUA fault < cutoff, lalu SARING channel task_* di PHP
     * (hindari ketergantungan operator $not di NBI; volume fault kecil, ~puluhan).
     * Read-only (paging skip, belum ada yang dihapus).
     *
     * @return array<int, array<string, mixed>> baris fault channel NON-task
     */
    private function collectNonTaskFaultsOlderThan(GenieAcsClientService $genie, string $cutoffIso): array
    {
        $all = [];
        $skip = 0;
        while (true) {
            $page = $genie->getFaults(['timestamp' => ['$lt' => $cutoffIso]], ['_id', 'channel'], self::FAULT_PAGE, $skip);
            if ($page === []) {
                break;
            }
            foreach ($page as $f) {
                $channel = (string) ($f['channel'] ?? '');
                if ($channel === '' || str_starts_with($channel, 'task_')) {
                    continue; // task_* diurus jalur pasangan/yatim, bukan retensi ini
                }
                $all[] = $f;
            }
            if (count($page) < self::FAULT_PAGE) {
                break;
            }
            $skip += self::FAULT_PAGE;
        }

        return $all;
    }

    /**
     * @param  array<int, array<string, mixed>>  $faults
     * @return array<string, int>
     */
    private function countByChannel(array $faults): array
    {
        $byChannel = [];
        foreach ($faults as $f) {
            $ch = (string) ($f['channel'] ?? '?');
            $byChannel[$ch] = ($byChannel[$ch] ?? 0) + 1;
        }
        ksort($byChannel);

        return $byChannel;
    }

    /**
     * v0.29.2 — hapus fault NON-task (daftar sudah dikumpulkan read-only).
     * Throttle ~≤50/detik (jeda 1 dtk tiap 50) — volume kecil, tetap sopan ke NBI.
     *
     * @param  array<int, array<string, mixed>>  $faults
     */
    private function pruneNonTaskFaults(GenieAcsClientService $genie, array $faults): int
    {
        $deleted = 0;
        $n = 0;
        foreach ($faults as $f) {
            if (! isset($f['_id'])) {
                continue;
            }
            if ($genie->deleteFault((string) $f['_id'])) {
                $deleted++;
            }
            $n++;
            if ($n % 50 === 0) {
                Sleep::for(1)->second();
            }
        }

        return $deleted;
    }

    private function customerLabel(?string $genieId): string
    {
        if ($genieId === null) {
            return '(tanpa device id)';
        }
        $cpe = CpeDevice::withoutGlobalScopes()->where('genieacs_device_id', $genieId)->with('customer')->first();
        if ($cpe === null) {
            return '(tak terikat cpe_devices)';
        }

        return $cpe->customer?->name ?? "CpeDevice #{$cpe->id} (tanpa customer)";
    }
}
