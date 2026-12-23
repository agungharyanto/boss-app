<div class="max-w-2xl mx-auto py-6 px-4">
    <h1 class="text-xl font-semibold text-gray-900 mb-1">Bot WhatsApp Pelanggan</h1>
    <p class="text-sm text-gray-500 mb-6">
        Menu otomatis + ganti SSID/password WiFi mandiri lewat WhatsApp. Saat Mode Uji
        (daftar nomor izin), bot <strong>hanya</strong> menjawab nomor di daftar; nomor lain tidak dibalas bot.
    </p>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 border border-green-200 text-green-800 px-4 py-2 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-5 bg-white border border-gray-200 rounded-lg p-5">
        <label class="flex items-center gap-3">
            <input type="checkbox" wire:model="enabled" class="rounded border-gray-300">
            <span class="text-sm font-medium text-gray-800">Aktifkan Bot</span>
            <span class="text-xs {{ $enabled ? 'text-green-600' : 'text-gray-400' }}">
                {{ $enabled ? 'AKTIF' : 'MATI' }}
            </span>
        </label>

        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Daftar Nomor Izin (Mode Uji)</label>
            <textarea wire:model="allowedNumbers" rows="4"
                class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm font-mono"
                placeholder="6287884374939&#10;628123456789"></textarea>
            <p class="text-xs text-gray-500 mt-1">
                Satu nomor per baris (atau pisah koma). Dinormalisasi otomatis ke format 62...
                Kosongkan untuk tidak melayani siapa pun. Default rilis: hanya nomor uji.
            </p>
            @error('allowedNumbers') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Jeda CS (menit)</label>
                <input type="number" wire:model="csPauseMinutes" min="1" max="1440"
                    class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">
                <p class="text-xs text-gray-500 mt-1">Bot diam selama ini setelah serah ke CS (default 120 = 2 jam).</p>
                @error('csPauseMinutes') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Idle Percakapan (menit)</label>
                <input type="number" wire:model="idleMinutes" min="5" max="120"
                    class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">
                <p class="text-xs text-gray-500 mt-1">Tanpa balasan selama ini → sesi berakhir, kembali ke menu.</p>
                @error('idleMinutes') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Batas Ganti SSID / hari</label>
                <input type="number" wire:model="ssidDailyLimit" min="0" max="20"
                    class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">
                @error('ssidDailyLimit') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Batas Ganti Password / hari</label>
                <input type="number" wire:model="passwordDailyLimit" min="0" max="20"
                    class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm">
                @error('passwordDailyLimit') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="pt-2">
            <button type="submit"
                class="inline-flex items-center px-4 py-2 bg-primary text-white text-sm font-medium rounded-md hover:opacity-90">
                Simpan
            </button>
        </div>
    </form>
</div>
