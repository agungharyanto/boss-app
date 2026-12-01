<div class="p-4 sm:p-6 max-w-2xl mx-auto">
    <h1 class="text-xl font-semibold mb-4">Pengaturan Outage Engine</h1>

    @if (session('outage-settings-saved'))
        <div class="mb-3 rounded-md bg-green-50 text-green-800 px-3 py-2 text-sm">{{ session('outage-settings-saved') }}</div>
    @endif

    <form wire:submit="save" class="space-y-4 rounded-lg border border-gray-200 bg-white p-4">
        <label class="flex items-center gap-2">
            <input type="checkbox" wire:model="outage_enabled" class="rounded border-gray-300">
            <span class="text-sm font-medium">Aktifkan deteksi gangguan</span>
        </label>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium mb-1">Masa tenggang (menit)</label>
                <input type="number" wire:model="grace_minutes" class="w-full border-gray-300 rounded-md text-sm">
                @error('grace_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Min. pelanggan untuk insiden massal/VLAN</label>
                <input type="number" wire:model="mass_min_customers" class="w-full border-gray-300 rounded-md text-sm">
                @error('mass_min_customers')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Jendela massal (menit)</label>
                <input type="number" wire:model="mass_window_minutes" class="w-full border-gray-300 rounded-md text-sm">
                @error('mass_window_minutes')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Min. pelanggan untuk insiden ODP</label>
                <input type="number" wire:model="odp_min_customers" class="w-full border-gray-300 rounded-md text-sm">
                @error('odp_min_customers')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Rasio ODP (%)</label>
                <input type="number" wire:model="odp_ratio" class="w-full border-gray-300 rounded-md text-sm">
                @error('odp_ratio')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Retensi transisi (hari)</label>
                <input type="number" wire:model="retention_transition_days" class="w-full border-gray-300 rounded-md text-sm">
                @error('retention_transition_days')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Retensi insiden selesai (hari)</label>
                <input type="number" wire:model="retention_incident_days" class="w-full border-gray-300 rounded-md text-sm">
                @error('retention_incident_days')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
            </div>
        </div>

        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-md text-sm">Simpan</button>
    </form>
</div>
