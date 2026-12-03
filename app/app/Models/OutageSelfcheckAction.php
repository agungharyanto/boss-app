<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.2 Outage Engine — satu baris per langkah self-check PPPoE (verifikasi/
 * perbaikan), termasuk baris mode=simulasi ("akan …", nol tulis). Ditulis
 * OutageSelfCheckService (command lintas-tenant tanpa Auth → tenant_id
 * eksplisit, TANPA BelongsToTenant) dan aksi manual UI (performed_by terisi).
 */
class OutageSelfcheckAction extends Model
{
    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'cpe_device_id',
        'mode',
        'step',
        'result',
        'reason',
        'verification',
        'genieacs_task_id',
        'performed_by',
    ];

    protected function casts(): array
    {
        return [
            'verification' => 'array',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function cpeDevice(): BelongsTo
    {
        return $this->belongsTo(CpeDevice::class);
    }

    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    public function stepLabel(): string
    {
        return match ($this->step) {
            'verify' => 'Verifikasi',
            'recreate_wan' => 'Buat ulang WAN',
            'repush_credentials' => 'Tempel ulang PPPoE',
            'reboot_manual' => 'Reboot',
            default => $this->step,
        };
    }

    public function modeLabel(): string
    {
        return match ($this->mode) {
            'otomatis' => 'Otomatis',
            'manual' => 'Manual',
            default => 'Simulasi',
        };
    }

    public function resultLabel(): string
    {
        return match ($this->result) {
            'success' => 'Berhasil',
            'failed' => 'Gagal',
            'simulated' => 'Simulasi',
            'skipped' => 'Dilewati',
            default => $this->result,
        };
    }
}
