<?php

namespace Tests\Feature\Outage;

use App\Services\Network\Outage\RadacctLinkReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * v0.10.1 — reader radacct NYATA diuji terhadap koneksi `radius` yang
 * di-override ke sqlite in-memory (JANGAN sentuh radius_db live). Fokus:
 * aturan zombie (sesi terbuka tapi acctupdatetime basi ≠ up) + sesi terbaru
 * per username.
 */
class RadacctLinkReaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.radius' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);
        DB::purge('radius');

        Schema::connection('radius')->create('radacct', function ($t) {
            $t->bigIncrements('radacctid');
            $t->string('username');
            $t->dateTime('acctstarttime')->nullable();
            $t->dateTime('acctstoptime')->nullable();
            $t->dateTime('acctupdatetime')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->string('nasportid')->nullable();
            $t->string('acctterminatecause')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::connection('radius')->dropIfExists('radacct');
        parent::tearDown();
    }

    private function insert(array $row): void
    {
        DB::connection('radius')->table('radacct')->insert(array_merge([
            'acctstoptime' => null,
            'acctupdatetime' => null,
            'nasipaddress' => '172.23.195.6',
            'nasportid' => 'vlan10',
            'acctterminatecause' => null,
        ], $row));
    }

    public function test_zombie_open_session_with_stale_update_is_not_up(): void
    {
        // u1: dua sesi terbuka (zombie); yang TERBARU acctupdatetime basi (30 mnt).
        $this->insert(['username' => 'u1', 'acctstarttime' => now()->subHours(5)->toDateTimeString(), 'acctupdatetime' => now()->subHours(5)->toDateTimeString()]);
        $this->insert(['username' => 'u1', 'acctstarttime' => now()->subHours(2)->toDateTimeString(), 'acctupdatetime' => now()->subMinutes(30)->toDateTimeString()]);

        // u2: sesi terbuka SEGAR (5 mnt) → up.
        $this->insert(['username' => 'u2', 'acctstarttime' => now()->subHour()->toDateTimeString(), 'acctupdatetime' => now()->subMinutes(5)->toDateTimeString(), 'nasportid' => 'vlan131']);

        $reader = new RadacctLinkReader;
        $out = $reader->latestByUsername(['u1', 'u2', 'u3']);

        $this->assertArrayHasKey('u1', $out);
        $this->assertFalse($out['u1']['pppoe_up'], 'zombie dengan update basi tidak boleh dianggap up');
        $this->assertSame('vlan10', $out['u1']['nas_port_id']);

        $this->assertTrue($out['u2']['pppoe_up']);
        $this->assertSame('vlan131', $out['u2']['nas_port_id']);

        $this->assertArrayNotHasKey('u3', $out);
    }

    public function test_closed_latest_session_is_down(): void
    {
        $this->insert(['username' => 'u1', 'acctstarttime' => now()->subHour()->toDateTimeString(), 'acctstoptime' => now()->subMinutes(10)->toDateTimeString(), 'acctupdatetime' => now()->subMinutes(10)->toDateTimeString(), 'acctterminatecause' => 'Lost-Carrier']);

        $reader = new RadacctLinkReader;
        $out = $reader->latestByUsername(['u1']);

        $this->assertFalse($out['u1']['pppoe_up']);
        $this->assertSame('Lost-Carrier', $out['u1']['terminate_cause']);
    }

    public function test_usernames_with_any_history(): void
    {
        $this->insert(['username' => 'u1', 'acctstarttime' => now()->subYear()->toDateTimeString(), 'acctstoptime' => now()->subYear()->toDateTimeString()]);

        $reader = new RadacctLinkReader;
        $this->assertSame(['u1'], $reader->usernamesWithAnyHistory(['u1', 'u2']));
    }
}
