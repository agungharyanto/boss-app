<?php

namespace App\Livewire\Network;

use App\Models\CpeDevice;
use App\Models\CpeWifiManualRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\UnauthorizedException;
use Livewire\Component;

/**
 * v0.29.3 (2.5) — panel "Permintaan Ganti WiFi (Manual)" di halaman Detail CPE.
 * Menampilkan permintaan ganti WiFi via bot yang GAGAL otomatis & perlu
 * dikerjakan teknisi manual. Password baru hanya ditampilkan untuk izin
 * cpe_devices.manage; di-redact (null) begitu ditandai selesai (atau 7 hari
 * via cpe:prune-wifi-manual-requests). Komponen menggate dirinya sendiri.
 */
class CpeWifiManualRequests extends Component
{
    public CpeDevice $cpeDevice;

    public function mount(CpeDevice $cpeDevice): void
    {
        $this->authorize('view', $cpeDevice);
        $this->cpeDevice = $cpeDevice;
    }

    public function markDone(int $requestId): void
    {
        if (! Auth::user()->can('manage', $this->cpeDevice)) {
            throw new UnauthorizedException('Tidak berizin menandai selesai.');
        }

        $request = CpeWifiManualRequest::query()
            ->where('cpe_device_id', $this->cpeDevice->id)
            ->where('status', CpeWifiManualRequest::STATUS_PENDING)
            ->find($requestId);

        if ($request === null) {
            return;
        }

        $request->update([
            'status' => CpeWifiManualRequest::STATUS_DONE,
            'resolved_at' => now(),
            'resolved_by' => Auth::id(),
            // Redaksi rahasia begitu selesai.
            'new_secret' => null,
            'secret_redacted_at' => now(),
        ]);

        $this->dispatch('wifi-manual-request-resolved');
    }

    public function render()
    {
        $pending = CpeWifiManualRequest::query()
            ->where('cpe_device_id', $this->cpeDevice->id)
            ->where('status', CpeWifiManualRequest::STATUS_PENDING)
            ->orderByDesc('id')
            ->get();

        return view('livewire.network.cpe-wifi-manual-requests', [
            'pending' => $pending,
            'canManage' => Auth::user()->can('manage', $this->cpeDevice),
        ]);
    }
}
