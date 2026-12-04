<?php

namespace Tests\Feature\Outage;

use App\Enums\LinkStatus;
use App\Services\Network\Outage\LinkStatusResolver;
use Tests\TestCase;

/**
 * v0.10.2 — matriks status gabungan (sumber logika tunggal).
 */
class LinkStatusResolverTest extends TestCase
{
    private function classify(array $s): LinkStatus
    {
        return (new LinkStatusResolver)->classify(array_merge([
            'ever_seen' => true, 'pppoe_up' => false, 'too_old' => false,
            'vlan9' => null, 'prev_status' => null, 'in_grace' => false,
        ], $s));
    }

    public function test_radacct_up_beats_vlan9_down(): void
    {
        // v0.10.2.1 (M3): PPPoE hidup menang — Down HANYA bila radacct tidak up.
        $this->assertSame(LinkStatus::Online, $this->classify(['vlan9' => 'down', 'pppoe_up' => true]));
    }

    public function test_vlan9_down_without_radacct_is_down(): void
    {
        $this->assertSame(LinkStatus::Down, $this->classify(['vlan9' => 'down', 'pppoe_up' => false]));
    }

    public function test_vlan9_down_stale_is_down_stale(): void
    {
        $this->assertSame(LinkStatus::DownStale, $this->classify(['vlan9' => 'down', 'pppoe_up' => false, 'down_stale' => true]));
    }

    public function test_radacct_up_is_online(): void
    {
        $this->assertSame(LinkStatus::Online, $this->classify(['pppoe_up' => true, 'vlan9' => 'up']));
    }

    public function test_vlan9_up_radacct_down_seen_is_pppoe_check(): void
    {
        $this->assertSame(LinkStatus::PppoeCheck, $this->classify(['vlan9' => 'up', 'ever_seen' => true]));
    }

    public function test_vlan9_up_never_seen_is_online_vlan9(): void
    {
        $this->assertSame(LinkStatus::OnlineVlan9, $this->classify(['vlan9' => 'up', 'ever_seen' => false]));
    }

    public function test_vlan9_up_too_old_is_online_vlan9(): void
    {
        $this->assertSame(LinkStatus::OnlineVlan9, $this->classify(['vlan9' => 'up', 'ever_seen' => true, 'too_old' => true]));
    }

    public function test_selfcheck_terminal_is_sticky_under_vlan9_up(): void
    {
        $this->assertSame(LinkStatus::OnlineExternal, $this->classify(['vlan9' => 'up', 'prev_status' => LinkStatus::OnlineExternal]));
        $this->assertSame(LinkStatus::PppoeIssue, $this->classify(['vlan9' => 'up', 'prev_status' => LinkStatus::PppoeIssue]));
        $this->assertSame(LinkStatus::SelfcheckManual, $this->classify(['vlan9' => 'up', 'prev_status' => LinkStatus::SelfcheckManual]));
    }

    public function test_vlan9_unknown_is_suspect(): void
    {
        $this->assertSame(LinkStatus::Suspect, $this->classify(['vlan9' => 'unknown']));
    }

    public function test_no_vlan9_never_seen_is_unmonitored(): void
    {
        $this->assertSame(LinkStatus::Unmonitored, $this->classify(['vlan9' => null, 'ever_seen' => false]));
    }

    public function test_no_vlan9_in_grace_is_checking(): void
    {
        $this->assertSame(LinkStatus::Checking, $this->classify(['vlan9' => null, 'in_grace' => true]));
    }
}
