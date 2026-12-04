<?php

namespace App\Models;

use App\Enums\LinkStatus;
use App\Enums\Vlan9State;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — SATU baris per subscription (status koneksi
 * terkini). Ditulis LinkStatusEvaluator (command lintas-tenant tanpa Auth,
 * tenant_id di-set eksplisit); dibaca UI yang auto-scoped lewat
 * BelongsToTenant saat ada Auth.
 */
class CustomerLinkState extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'pppoe_username',
        'pppoe_up',
        'pppoe_changed_at',
        'last_terminate_cause',
        'nas_ip',
        'nas_port_id',
        'vlan9_state',
        'vlan9_checked_at',
        'vlan9_source',
        'last_vlan9_up_at',
        'vlan9_fail_count',
        'pppoe_verified_at',
        'pppoe_modem_status',
        'pppoe_source',
        'selfcheck_state',
        'selfcheck_last_attempt_at',
        'selfcheck_attempts',
        'status',
        'status_since',
        'down_detected_at',
        'current_incident_id',
    ];

    protected function casts(): array
    {
        return [
            'pppoe_up' => 'boolean',
            'pppoe_changed_at' => 'datetime',
            'vlan9_checked_at' => 'datetime',
            'last_vlan9_up_at' => 'datetime',
            'vlan9_fail_count' => 'integer',
            'pppoe_verified_at' => 'datetime',
            'pppoe_modem_status' => 'array',
            'selfcheck_last_attempt_at' => 'datetime',
            'selfcheck_attempts' => 'integer',
            'status_since' => 'datetime',
            'down_detected_at' => 'datetime',
            'status' => LinkStatus::class,
            'vlan9_state' => Vlan9State::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function currentIncident(): BelongsTo
    {
        return $this->belongsTo(OutageIncident::class, 'current_incident_id');
    }

    /**
     * v0.10.2 — label sumber kebenaran PPPoE terkini untuk UI.
     */
    public function pppoeSourceLabel(): ?string
    {
        return match ($this->pppoe_source) {
            'radacct' => 'radacct (boss-radius)',
            'external' => 'Modem (di luar boss-radius)',
            'unknown' => 'Belum diketahui',
            default => null,
        };
    }

    /**
     * v0.10.2 — ringkasan status modem PPPoE dari verifikasi self-check
     * (TANPA password): status koneksi + IP + error + uptime.
     */
    public function pppoeModemSummary(): ?string
    {
        $m = $this->pppoe_modem_status;
        if (! is_array($m) || $m === []) {
            return null;
        }
        $parts = [];
        if (! empty($m['connection_status'])) {
            $parts[] = $m['connection_status'];
        }
        if (! empty($m['external_ip']) && $m['external_ip'] !== '0.0.0.0') {
            $parts[] = 'IP '.$m['external_ip'];
        }
        if (! empty($m['last_error']) && $m['last_error'] !== 'ERROR_NONE') {
            $parts[] = $m['last_error'];
        }
        if (array_key_exists('enable', $m) && $m['enable'] === false) {
            $parts[] = 'nonaktif';
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * v0.10.1 EVALUATOR 2 — label sumber pengecekan VLAN 9 untuk UI.
     */
    public function vlan9SourceLabel(): ?string
    {
        return match ($this->vlan9_source) {
            'probe' => 'Probe WireGuard',
            'tr069' => 'TR-069 (GenieACS)',
            'arp' => 'ARP router',
            'arp-ping' => 'arp-ping router',
            default => null,
        };
    }

    /**
     * Keterangan ringkas "VLAN 9 terakhir dicek": waktu + state + sumber;
     * bila PPPoE sedang up, cek VLAN 9 adalah sisa dari saat terakhir putus.
     */
    public function vlan9CheckedSummary(): string
    {
        if ($this->vlan9_checked_at === null) {
            return 'belum';
        }

        $parts = $this->vlan9_checked_at->translatedFormat('d M H:i');
        $parts .= ' ('.($this->vlan9_state?->label() ?? '-').')';
        $source = $this->vlan9SourceLabel();
        if ($source !== null) {
            $parts .= ' · '.$source;
        }
        if ($this->pppoe_up) {
            $parts .= ' · dicek saat PPPoE putus';
        }

        return $parts;
    }
}
