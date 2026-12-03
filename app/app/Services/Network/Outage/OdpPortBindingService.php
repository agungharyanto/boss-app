<?php

namespace App\Services\Network\Outage;

use App\Enums\OdpPortStatus;
use App\Enums\SubscriptionStatus;
use App\Models\OdpPort;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * v0.10.1 Outage Engine — ikat/lepas port ODP ↔ subscription
 * (odp_ports.subscription_id, kolom sudah ada). 1 port = 1 subscription
 * Active, tenant sama, cegah dobel. Catatan audit sederhana lewat log.
 */
class OdpPortBindingService
{
    public function bind(OdpPort $port, Subscription $subscription, ?int $actorId = null): OdpPort
    {
        return DB::transaction(function () use ($port, $subscription, $actorId) {
            $port->refresh();

            if ($subscription->status !== SubscriptionStatus::Active) {
                throw new RuntimeException('Hanya langganan Aktif yang bisa diikat ke port ODP.');
            }

            $odp = $port->odp;
            if ($odp !== null && $odp->tenant_id !== $subscription->tenant_id) {
                throw new RuntimeException('Port ODP dan langganan harus satu tenant.');
            }

            if ($port->subscription_id !== null && $port->subscription_id !== $subscription->id) {
                throw new RuntimeException('Port ODP ini sudah terikat ke langganan lain.');
            }

            $otherPort = OdpPort::where('subscription_id', $subscription->id)
                ->where('id', '!=', $port->id)
                ->first();
            if ($otherPort !== null) {
                throw new RuntimeException('Langganan ini sudah terikat ke port ODP lain (port #'.$otherPort->id.').');
            }

            $port->update([
                'subscription_id' => $subscription->id,
                'status' => OdpPortStatus::Used->value,
            ]);

            Log::info('OdpPortBinding: ikat port', [
                'odp_port_id' => $port->id,
                'odp_id' => $port->odp_id,
                'subscription_id' => $subscription->id,
                'actor_id' => $actorId,
            ]);

            return $port->refresh();
        });
    }

    public function unbind(OdpPort $port, ?int $actorId = null): OdpPort
    {
        return DB::transaction(function () use ($port, $actorId) {
            $port->refresh();
            $prevSub = $port->subscription_id;

            $port->update([
                'subscription_id' => null,
                'status' => OdpPortStatus::Available->value,
            ]);

            Log::info('OdpPortBinding: lepas port', [
                'odp_port_id' => $port->id,
                'odp_id' => $port->odp_id,
                'subscription_id' => $prevSub,
                'actor_id' => $actorId,
            ]);

            return $port->refresh();
        });
    }
}
