<?php

namespace Tests\Feature\Network;

use App\Models\Nas;
use App\Models\OltDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * v0.10.1 PRASYARAT INFRA (B) — the single DB-driven source of truth for
 * "which management subnets does this NAS own", consumed identically by
 * VpnProvisioningService (initial AllowedIPs), VpnSyncRouteFragments
 * (per-minute AllowedIPs/SNAT rewrite) and VpnScriptService (router peer
 * allowed-address gateway /32 gating).
 */
class NasWireguardManagementSubnetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.vpn.olt_management_subnet' => '10.168.100.0/24']);
    }

    public function test_tr069_subnet_is_returned_with_the_tr069_role(): void
    {
        $nas = Nas::factory()->create(['tr069_management_subnet' => '10.1.0.0/20']);

        $this->assertSame(
            [['subnet' => '10.1.0.0/20', 'role' => 'tr069']],
            $nas->wireguardManagementSubnets()
        );
        $this->assertTrue($nas->hasWireguardManagementSubnet());
    }

    public function test_olt_subnet_is_returned_only_when_the_nas_has_a_registered_olt(): void
    {
        $withOlt = Nas::factory()->create(['tr069_management_subnet' => null]);
        OltDevice::factory()->create(['nas_id' => $withOlt->id]);

        $this->assertSame(
            [['subnet' => '10.168.100.0/24', 'role' => 'olt']],
            $withOlt->wireguardManagementSubnets()
        );

        $withoutOlt = Nas::factory()->create(['tr069_management_subnet' => null]);
        $this->assertSame([], $withoutOlt->wireguardManagementSubnets());
        $this->assertFalse($withoutOlt->hasWireguardManagementSubnet());
    }

    public function test_both_subnets_are_returned_tr069_first_then_olt(): void
    {
        $nas = Nas::factory()->create(['tr069_management_subnet' => '10.1.0.0/20']);
        OltDevice::factory()->create(['nas_id' => $nas->id]);

        $this->assertSame(
            [
                ['subnet' => '10.1.0.0/20', 'role' => 'tr069'],
                ['subnet' => '10.168.100.0/24', 'role' => 'olt'],
            ],
            $nas->wireguardManagementSubnets()
        );
    }

    public function test_olt_subnet_is_omitted_when_the_global_config_is_unset(): void
    {
        config(['services.vpn.olt_management_subnet' => null]);
        $nas = Nas::factory()->create(['tr069_management_subnet' => null]);
        OltDevice::factory()->create(['nas_id' => $nas->id]);

        $this->assertSame([], $nas->wireguardManagementSubnets());
    }
}
