<?php

namespace Tests\Feature\Network;

use App\Enums\VpnAccountStatus;
use App\Models\Nas;
use App\Models\OltDevice;
use App\Models\VpnAccount;
use App\Models\VpnWireguardNasBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * v0.8.1 fragment+reconcile (replaces the OSPF experiment — see CLAUDE.md).
 * v0.8.4 — "current node" now comes from `wg-status-*` files written by
 * each WireGuard node's own `wg show wg0 dump` (see VpnSyncRouteFragments's
 * own docblock), not from a RouterOsGateway call — these tests write fake
 * `wg-status-*` files directly instead of binding a fake gateway.
 */
class VpnSyncRouteFragmentsTest extends TestCase
{
    use RefreshDatabase;

    private string $wgDataDir;

    private string $routesDir;

    private string $peersDir;

    private string $mgmtDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wgDataDir = sys_get_temp_dir().'/vpn-wg-data-test-'.uniqid();
        $this->routesDir = "{$this->wgDataDir}/routes";
        $this->peersDir = "{$this->wgDataDir}/peers";
        $this->mgmtDir = "{$this->wgDataDir}/mgmt";

        File::makeDirectory($this->wgDataDir, 0777, true);

        config([
            'services.vpn.routes_dir' => $this->routesDir,
            'services.vpn.wg_peers_dir' => $this->peersDir,
            'services.vpn.wg_mgmt_dir' => $this->mgmtDir,
            'services.vpn.wireguard_node_ips' => [
                51820 => '172.28.0.11',
                51821 => '172.28.0.4',
                51822 => '172.28.0.5',
            ],
            'services.vpn.olt_management_subnet' => '10.168.100.0/24',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->wgDataDir);

        parent::tearDown();
    }

    /**
     * Writes a fake `wg-status-{hostname}` file matching real `wg show wg0
     * dump` tab-delimited output — line 1 is the interface line (own
     * listen-port in column 3), each entry in $peers becomes one peer line
     * with the given public key and handshake timestamp (column 5).
     *
     * @param  array<int, array{publicKey: string, handshakeAt: int}>  $peers
     */
    private function writeNodeStatus(string $hostname, int $listenPort, array $peers): void
    {
        $lines = ['REDACTED'."\t".'node-own-pubkey'."\t".$listenPort."\t".'off'];

        foreach ($peers as $peer) {
            $lines[] = implode("\t", [
                $peer['publicKey'],
                '(none)',
                '203.0.113.1:51820',
                '10.0.0.0/24',
                $peer['handshakeAt'],
                '1024',
                '2048',
                '25',
            ]);
        }

        File::put("{$this->wgDataDir}/wg-status-{$hostname}", implode("\n", $lines)."\n");
    }

    private function fragmentPath(Nas $nas): string
    {
        return "{$this->routesDir}/nas-{$nas->id}.conf";
    }

    private function peerPath(Nas $nas): string
    {
        return "{$this->peersDir}/nas-{$nas->id}.conf";
    }

    private function mgmtPath(Nas $nas): string
    {
        return "{$this->mgmtDir}/nas-{$nas->id}.conf";
    }

    /**
     * @param  array<int, array{subnet: string, role?: string}>  $mgmt
     */
    private function makeWgNas(?string $tr069, string $internalIp, string $gatewayIp, string $publicKey, bool $withOlt = false): Nas
    {
        $nas = Nas::factory()->provisioned()->create(['tr069_management_subnet' => $tr069]);
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => $publicKey, 'internal_ip' => $internalIp,
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
            'gateway_ip' => $gatewayIp, 'router_ip' => $internalIp,
        ]);
        if ($withOlt) {
            OltDevice::factory()->create(['nas_id' => $nas->id]);
        }

        return $nas;
    }

    // --- v0.10.1 PRASYARAT INFRA (B) — AllowedIPs follows nas columns ---

    public function test_rewrites_peer_allowed_ips_from_tr069_column(): void
    {
        $nas = $this->makeWgNas('10.1.0.0/20', '172.23.195.6', '172.23.195.5', 'pubkey-ro');

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $peer = File::get($this->peerPath($nas));
        $this->assertStringContainsString('PublicKey = pubkey-ro', $peer);
        $this->assertStringContainsString('AllowedIPs = 172.23.195.6/32, 10.1.0.0/20', $peer);
        // No OLT for this NAS — must not appear.
        $this->assertStringNotContainsString('10.168.100.0/24', $peer);
    }

    public function test_rewrites_peer_allowed_ips_with_olt_subnet_only_when_nas_has_an_olt(): void
    {
        $nas = $this->makeWgNas(null, '172.23.195.2', '172.23.195.1', 'pubkey-x86', withOlt: true);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $peer = File::get($this->peerPath($nas));
        $this->assertStringContainsString('AllowedIPs = 172.23.195.2/32, 10.168.100.0/24', $peer);
        $this->assertStringNotContainsString('10.1.0.0/20', $peer);
    }

    /**
     * The core of this sprint: a TR-069 subnet reassigned from NAS#1 to
     * NAS#3 (as happened live for 10.1.0.0/20) must leave NAS#1's peer
     * AllowedIPs and appear on NAS#3's — without any revoke/reprovision,
     * purely from the DB columns on each sync. Simulates the stale starting
     * state (NAS#1's fragment still claiming it) to prove it's rewritten
     * away, not just that NAS#3 gains it.
     */
    public function test_a_tr069_subnet_moved_between_nas_follows_its_owner_in_allowed_ips(): void
    {
        // NAS#1 (x86): used to own 10.1.0.0/20, now tr069 NULL (OLT only).
        $nas1 = $this->makeWgNas(null, '172.23.195.2', '172.23.195.1', 'pubkey-x86', withOlt: true);
        // NAS#3 (ro-hotspot): now owns 10.1.0.0/20.
        $nas3 = $this->makeWgNas('10.1.0.0/20', '172.23.195.6', '172.23.195.5', 'pubkey-ro');

        // Stale on-disk state from before the move: NAS#1's peer still
        // claims 10.1.0.0/20 (exactly the live bug).
        File::makeDirectory($this->peersDir, 0777, true);
        File::put(
            $this->peerPath($nas1),
            "[Peer]\nPublicKey = pubkey-x86\nAllowedIPs = 172.23.195.2/32, 10.1.0.0/20, 10.168.100.0/24\n"
        );

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $peer1 = File::get($this->peerPath($nas1));
        $peer3 = File::get($this->peerPath($nas3));

        // NAS#1 no longer claims the moved subnet (keeps its own OLT one).
        $this->assertStringNotContainsString('10.1.0.0/20', $peer1);
        $this->assertStringContainsString('AllowedIPs = 172.23.195.2/32, 10.168.100.0/24', $peer1);
        // NAS#3 now claims it.
        $this->assertStringContainsString('AllowedIPs = 172.23.195.6/32, 10.1.0.0/20', $peer3);
    }

    // --- Management-subnet fragments (per-NAS SNAT source of truth) ---

    public function test_writes_mgmt_fragment_with_tr069_role_and_owning_nas_gateway(): void
    {
        $nas = $this->makeWgNas('10.1.0.0/20', '172.23.195.6', '172.23.195.5', 'pubkey-ro');

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $mgmt = trim(File::get($this->mgmtPath($nas)));
        $this->assertSame('10.1.0.0/20 tr069 172.23.195.5', $mgmt);
    }

    public function test_writes_mgmt_fragment_with_olt_role_when_nas_has_an_olt(): void
    {
        $nas = $this->makeWgNas(null, '172.23.195.2', '172.23.195.1', 'pubkey-x86', withOlt: true);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $mgmt = trim(File::get($this->mgmtPath($nas)));
        $this->assertSame('10.168.100.0/24 olt 172.23.195.1', $mgmt);
    }

    public function test_mgmt_fragment_is_removed_when_the_nas_no_longer_owns_any_subnet(): void
    {
        $nas = $this->makeWgNas(null, '172.23.195.2', '172.23.195.1', 'pubkey-x86');
        File::makeDirectory($this->mgmtDir, 0777, true);
        File::put($this->mgmtPath($nas), "10.1.0.0/20 tr069 172.23.195.1\n");

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $this->assertFileDoesNotExist($this->mgmtPath($nas));
    }

    /**
     * WireGuard only lets ONE peer claim a given AllowedIPs CIDR — a
     * management subnet claimed by two NAS (a data error) must land on
     * exactly one (lowest nas_id), never both.
     */
    public function test_an_overlapping_management_subnet_is_assigned_to_only_the_lowest_nas(): void
    {
        $nasA = $this->makeWgNas('10.1.0.0/20', '172.23.195.2', '172.23.195.1', 'pubkey-a');
        $nasB = $this->makeWgNas('10.1.0.0/20', '172.23.195.6', '172.23.195.5', 'pubkey-b');

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        // Lower id (nasA) keeps it, both in AllowedIPs and the mgmt fragment.
        $this->assertStringContainsString('10.1.0.0/20', File::get($this->peerPath($nasA)));
        $this->assertFileExists($this->mgmtPath($nasA));
        $this->assertStringContainsString('10.1.0.0/20 tr069', File::get($this->mgmtPath($nasA)));

        // Higher id (nasB) must NOT also claim it.
        $this->assertStringNotContainsString('10.1.0.0/20', File::get($this->peerPath($nasB)));
        $this->assertFileDoesNotExist($this->mgmtPath($nasB));
    }

    public function test_writes_router_and_tr069_subnet_lines_for_an_active_nas(): void
    {
        $nas = Nas::factory()->provisioned()->create(['tr069_management_subnet' => '10.1.0.0/20']);
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-nas-1',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
            'gateway_ip' => '172.23.195.1', 'router_ip' => '172.23.195.2',
        ]);
        $this->writeNodeStatus('wireguard-node2', 51821, [
            ['publicKey' => 'pubkey-nas-1', 'handshakeAt' => time() - 30],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $content = File::get($this->fragmentPath($nas));
        $this->assertStringContainsString('172.23.195.2/32 via 172.28.0.4', $content);
        // v0.8.4 amendment — a route to gateway_ip was briefly asserted
        // here too; removed along with the production code that wrote it
        // (see VpnSyncRouteFragments's own docblock — gateway_ip is never
        // a real communication endpoint from FreeRADIUS's side).
        $this->assertStringNotContainsString('172.23.195.1/32', $content);
        $this->assertStringContainsString('10.1.0.0/20 via 172.28.0.4', $content);
        // No OLT registered for this NAS — must NOT appear.
        $this->assertStringNotContainsString('10.168.100.0/24', $content);
    }

    public function test_includes_olt_subnet_only_when_nas_has_a_registered_olt(): void
    {
        $nas = Nas::factory()->provisioned()->create(['tr069_management_subnet' => null]);
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-nas-3',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
            'gateway_ip' => '172.23.195.5', 'router_ip' => '172.23.195.6',
        ]);
        OltDevice::factory()->create(['nas_id' => $nas->id]);
        $this->writeNodeStatus('wireguard-node3', 51822, [
            ['publicKey' => 'pubkey-nas-3', 'handshakeAt' => time() - 5],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $content = File::get($this->fragmentPath($nas));
        $this->assertStringContainsString('10.168.100.0/24 via 172.28.0.5', $content);
    }

    public function test_undetectable_current_node_removes_any_existing_fragment_instead_of_leaving_it_stale(): void
    {
        $nas = Nas::factory()->provisioned()->create();
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-undetectable',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
        ]);
        File::makeDirectory($this->routesDir, 0777, true);
        File::put($this->fragmentPath($nas), "172.23.195.2/32 via 172.28.0.5\n");

        // No wg-status-* files at all — matches "no node has ever
        // handshaked with this public key", same as a router-unreachable
        // condition under the old mechanism.

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $this->assertFileDoesNotExist($this->fragmentPath($nas));
    }

    public function test_stale_handshake_beyond_threshold_is_treated_as_undetectable(): void
    {
        $nas = Nas::factory()->provisioned()->create();
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-stale',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
            'gateway_ip' => '172.23.195.1', 'router_ip' => '172.23.195.2',
        ]);
        // 301s old — 1s past the 300s staleness threshold.
        $this->writeNodeStatus('wireguard', 51820, [
            ['publicKey' => 'pubkey-stale', 'handshakeAt' => time() - 301],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $this->assertFileDoesNotExist($this->fragmentPath($nas));
    }

    public function test_revoked_account_gets_its_fragment_removed_even_if_it_still_exists_on_disk(): void
    {
        $nas = Nas::factory()->provisioned()->create();
        VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Revoked,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-revoked',
        ]);
        File::makeDirectory($this->routesDir, 0777, true);
        File::put($this->fragmentPath($nas), "172.23.195.2/32 via 172.28.0.5\n");

        $this->writeNodeStatus('wireguard', 51820, [
            ['publicKey' => 'pubkey-revoked', 'handshakeAt' => time() - 5],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $this->assertFileDoesNotExist($this->fragmentPath($nas));
    }

    public function test_two_different_nas_on_two_different_current_nodes_each_get_their_own_correct_fragment(): void
    {
        $nasA = Nas::factory()->provisioned()->create();
        $accountA = VpnAccount::factory()->create([
            'nas_id' => $nasA->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nasA->id}", 'public_key' => 'pubkey-a',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nasA->id, 'vpn_server_id' => $accountA->vpn_server_id,
            'gateway_ip' => '172.23.195.1', 'router_ip' => '172.23.195.2',
        ]);

        $nasB = Nas::factory()->provisioned()->create();
        $accountB = VpnAccount::factory()->create([
            'nas_id' => $nasB->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nasB->id}", 'public_key' => 'pubkey-b',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nasB->id, 'vpn_server_id' => $accountB->vpn_server_id,
            'gateway_ip' => '172.23.195.5', 'router_ip' => '172.23.195.6',
        ]);

        // NAS A is currently on node1 (51820), NAS B on node3 (51822) —
        // each node's own status file only knows about its own live peer.
        $this->writeNodeStatus('wireguard', 51820, [
            ['publicKey' => 'pubkey-a', 'handshakeAt' => time() - 10],
        ]);
        $this->writeNodeStatus('wireguard-node3', 51822, [
            ['publicKey' => 'pubkey-b', 'handshakeAt' => time() - 10],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $contentA = File::get($this->fragmentPath($nasA));
        $contentB = File::get($this->fragmentPath($nasB));
        $this->assertStringContainsString('172.23.195.2/32 via 172.28.0.11', $contentA);
        $this->assertStringContainsString('172.23.195.6/32 via 172.28.0.5', $contentB);
    }

    public function test_picks_the_node_with_the_freshest_handshake_when_the_same_public_key_appears_on_more_than_one_node(): void
    {
        // Every NAS peer is provisioned onto all 3 nodes at all times —
        // only the node with the genuinely freshest handshake should win,
        // never just "whichever status file happened to be read last".
        $nas = Nas::factory()->provisioned()->create();
        $account = VpnAccount::factory()->create([
            'nas_id' => $nas->id, 'protocol' => 'wireguard', 'status' => VpnAccountStatus::Active,
            'username' => "nas-{$nas->id}", 'public_key' => 'pubkey-multi',
        ]);
        VpnWireguardNasBlock::factory()->create([
            'nas_id' => $nas->id, 'vpn_server_id' => $account->vpn_server_id,
            'gateway_ip' => '172.23.195.1', 'router_ip' => '172.23.195.2',
        ]);

        // Stale on node1 (long-dead handshake from before an auto-switch).
        $this->writeNodeStatus('wireguard', 51820, [
            ['publicKey' => 'pubkey-multi', 'handshakeAt' => time() - 5000],
        ]);
        // Genuinely live on node2 — this one should win.
        $this->writeNodeStatus('wireguard-node2', 51821, [
            ['publicKey' => 'pubkey-multi', 'handshakeAt' => time() - 3],
        ]);

        $this->artisan('vpn:sync-route-fragments')->assertSuccessful();

        $content = File::get($this->fragmentPath($nas));
        $this->assertStringContainsString('172.23.195.2/32 via 172.28.0.4', $content);
    }
}
