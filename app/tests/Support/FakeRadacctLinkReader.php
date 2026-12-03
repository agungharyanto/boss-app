<?php

namespace Tests\Support;

use App\Services\Network\Outage\RadacctLinkReader;
use Illuminate\Support\Carbon;

/**
 * v0.10.1 Outage Engine — fake reader radacct untuk test LinkStatusEvaluator
 * tanpa menyentuh radius_db. $latest: map username => state; $history: daftar
 * username yang "pernah ada sesi".
 */
class FakeRadacctLinkReader extends RadacctLinkReader
{
    /** @var array<string, array{pppoe_up: bool, terminate_cause: ?string, nas_ip: ?string, nas_port_id: ?string, started_at: ?Carbon, updated_at: ?Carbon}> */
    public array $latest = [];

    /** @var array<int, string> */
    public array $history = [];

    public function latestByUsername(array $usernames): array
    {
        return array_intersect_key($this->latest, array_flip($usernames));
    }

    public function usernamesWithAnyHistory(array $usernames): array
    {
        return array_values(array_intersect($this->history, $usernames));
    }
}
