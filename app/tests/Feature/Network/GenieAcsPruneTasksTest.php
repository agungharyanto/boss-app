<?php

namespace Tests\Feature\Network;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * v0.29.1 — genieacs:prune-tasks (lewat NBI, bukan Mongo langsung):
 *  - dry-run (default) TIDAK menghapus apa pun;
 *  - --execute menghapus task lama + fault task_* pasangan/yatim, TIDAK
 *    menyentuh fault channel non-task.
 *
 * v0.29.2 — retensi fault channel NON-task (default / boss-* / dll.):
 *  - saklar config default OFF → tidak menghapus apa pun meski --execute;
 *  - saklar ON + --execute → hapus fault non-task > ambang, SARING task_*;
 *  - dry-run tak menghapus apa pun; ambang umur dipakai sebagai cutoff.
 */
class GenieAcsPruneTasksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $params
     */
    private static function query(array $params): array
    {
        return json_decode($params['query'] ?? '{}', true) ?: [];
    }

    private function fakeNbi(): void
    {
        Sleep::fake();
        $pageCall = 0;

        Http::fake([
            'genieacs-nbi:7557/tasks/*' => function ($request) use (&$pageCall) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $q = self::query($params);
                $ts = $q['timestamp'] ?? [];
                $limit = (int) ($params['limit'] ?? 0);

                if (isset($ts['$gte'])) {
                    // Daftar task yang DIPERTAHANKAN — kosong.
                    return Http::response([], 200, ['total' => '0']);
                }
                // timestamp $lt (task lama)
                if (isset($q['name'])) {
                    if (is_array($q['name']) && isset($q['name']['$nin'])) {
                        // Daftar task NON-probe (setParameterValues dll.).
                        return Http::response([
                            ['_id' => 'TASK-SPV', 'name' => 'setParameterValues', 'device' => 'OUI-PC-X', 'timestamp' => '2026-10-05T16:30:45.000Z'],
                        ], 200);
                    }

                    // Hitung per nama task.
                    return Http::response([], 200, ['total' => '0']);
                }
                if ($limit === 1) {
                    // Grand total.
                    return Http::response([], 200, ['total' => '2']);
                }
                // Page fetch (hapus) — sekali isi, lalu habis.
                $pageCall++;
                if ($pageCall === 1) {
                    return Http::response([
                        ['_id' => 'TASK1', 'name' => 'getParameterValues'],
                        ['_id' => 'TASK2', 'name' => 'setParameterValues'],
                    ], 200);
                }

                return Http::response([], 200);
            },
            'genieacs-nbi:7557/faults/*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $limit = (int) ($params['limit'] ?? 0);
                if ($limit === 1) {
                    return Http::response([], 200, ['total' => '2']);
                }

                return Http::response([
                    ['_id' => 'DEV-A:task_TASK1', 'channel' => 'task_TASK1'],
                    ['_id' => 'DEV-B:task_ORPHAN', 'channel' => 'task_ORPHAN'],
                ], 200);
            },
        ]);
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $this->fakeNbi();

        $this->artisan('genieacs:prune-tasks', ['--older-than-days' => 7])
            ->assertSuccessful();

        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_execute_deletes_old_tasks_and_paired_task_faults_only(): void
    {
        $this->fakeNbi();

        $this->artisan('genieacs:prune-tasks', ['--older-than-days' => 7, '--execute' => true])
            ->assertSuccessful();

        // Task lama dihapus.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/tasks/TASK1'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/tasks/TASK2'));

        // Fault channel task_* (pasangan + yatim) dihapus.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'task_TASK1'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'task_ORPHAN'));

        // Fault channel non-task tidak pernah diminta/dihapus (query di-scope
        // ke ^task_, jadi default/boss-auto-wan tak pernah tersentuh).
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), ':default'));
    }

    public function test_execute_keeps_fault_whose_task_is_retained(): void
    {
        // keep query mengembalikan TASK1 sebagai dipertahankan → fault-nya
        // TIDAK boleh dihapus.
        Sleep::fake();
        $pageCall = 0;
        Http::fake([
            'genieacs-nbi:7557/tasks/*' => function ($request) use (&$pageCall) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $q = self::query($params);
                $ts = $q['timestamp'] ?? [];
                $limit = (int) ($params['limit'] ?? 0);
                if (isset($ts['$gte'])) {
                    return Http::response([['_id' => 'TASK1']], 200, ['total' => '1']); // TASK1 DIPERTAHANKAN
                }
                if (isset($q['name'])) {
                    if (is_array($q['name']) && isset($q['name']['$nin'])) {
                        return Http::response([], 200);
                    }

                    return Http::response([], 200, ['total' => '0']);
                }
                if ($limit === 1) {
                    return Http::response([], 200, ['total' => '0']);
                }
                $pageCall++;

                return Http::response([], 200); // tak ada task lama untuk dihapus
            },
            'genieacs-nbi:7557/faults/*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                if ((int) ($params['limit'] ?? 0) === 1) {
                    return Http::response([], 200, ['total' => '1']);
                }

                return Http::response([['_id' => 'DEV-A:task_TASK1', 'channel' => 'task_TASK1']], 200);
            },
        ]);

        $this->artisan('genieacs:prune-tasks', ['--older-than-days' => 7, '--execute' => true])
            ->assertSuccessful();

        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), 'task_TASK1'));
    }

    /**
     * v0.29.2 — fake NBI untuk uji retensi fault NON-task. Faults GET dibedakan
     * berdasarkan query: ber-channel ^task_ (jalur task_*, kosong di sini) vs
     * ber-timestamp $lt (jalur collectNonTaskFaultsOlderThan: campuran
     * default/boss-auto-wan/task_* — task_* HARUS disaring PHP). Tasks kosong.
     */
    private function fakeNbiForFaultRetention(): void
    {
        Sleep::fake();
        Http::fake([
            'genieacs-nbi:7557/tasks/*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $q = self::query($params);
                if (isset($q['name']) && is_array($q['name']) && isset($q['name']['$nin'])) {
                    return Http::response([], 200);
                }

                return Http::response([], 200, ['total' => '0']);
            },
            'genieacs-nbi:7557/faults/*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response('', 200);
                }
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
                $q = self::query($params);
                // Hitungan/daftar task_* (query ber-channel regex) — kosong.
                if (isset($q['channel'])) {
                    return Http::response([], 200, ['total' => '0']);
                }

                // collectNonTaskFaultsOlderThan: query timestamp $lt, tanpa channel.
                return Http::response([
                    ['_id' => 'DEV-X:default', 'channel' => 'default'],
                    ['_id' => 'DEV-Y:boss-auto-wan', 'channel' => 'boss-auto-wan'],
                    ['_id' => 'DEV-Z:task_SHOULD_STAY', 'channel' => 'task_SHOULD_STAY'],
                ], 200);
            },
        ]);
    }

    public function test_non_task_fault_retention_is_off_by_default_even_with_execute(): void
    {
        config()->set('services.genieacs.fault_retention_enabled', false);
        $this->fakeNbiForFaultRetention();

        $this->artisan('genieacs:prune-tasks', ['--execute' => true])->assertSuccessful();

        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'default'));
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'boss-auto-wan'));
    }

    public function test_non_task_fault_retention_deletes_old_non_task_faults_when_switch_on(): void
    {
        config()->set('services.genieacs.fault_retention_enabled', true);
        $this->fakeNbiForFaultRetention();

        $this->artisan('genieacs:prune-tasks', ['--execute' => true])->assertSuccessful();

        // Fault channel non-task (default + boss-auto-wan residu) dihapus.
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'default'));
        Http::assertSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/faults/') && str_contains($r->url(), 'boss-auto-wan'));
        // task_* yang ikut terbawa query timestamp DISARING di PHP → tak dihapus
        // lewat jalur retensi ini (itu jalur pasangan/yatim yang terpisah).
        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), 'task_SHOULD_STAY'));
    }

    public function test_non_task_fault_retention_dry_run_deletes_nothing_even_when_switch_on(): void
    {
        config()->set('services.genieacs.fault_retention_enabled', true);
        $this->fakeNbiForFaultRetention();

        $this->artisan('genieacs:prune-tasks')->assertSuccessful(); // default dry-run

        Http::assertNotSent(fn ($r) => $r->method() === 'DELETE');
    }

    public function test_non_task_fault_retention_uses_the_age_threshold_cutoff(): void
    {
        config()->set('services.genieacs.fault_retention_enabled', true);
        $this->fakeNbiForFaultRetention();

        $this->artisan('genieacs:prune-tasks', ['--execute' => true, '--fault-older-than-days' => 30])
            ->assertSuccessful();

        Http::assertSent(function ($r) {
            if ($r->method() !== 'GET' || ! str_contains($r->url(), '/faults/')) {
                return false;
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $params);
            $q = json_decode($params['query'] ?? '{}', true) ?: [];
            if (! isset($q['timestamp']['$lt'])) {
                return false;
            }
            $cutoff = \Illuminate\Support\Carbon::parse($q['timestamp']['$lt']);

            return abs($cutoff->diffInDays(now()) - 30) < 1.0;
        });
    }
}
