<div>
    @if ($pending->isNotEmpty())
        <div class="bg-white border border-amber-300 rounded-lg p-4 shadow-sm">
            <h2 class="text-sm font-semibold text-amber-700 uppercase tracking-wide mb-3">
                {{ __('Permintaan Ganti WiFi — Perlu Dikerjakan Manual') }}
                <span class="ml-1 inline-flex items-center justify-center text-xs font-bold text-white bg-amber-500 rounded-full w-5 h-5">{{ $pending->count() }}</span>
            </h2>

            <p class="text-xs text-gray-500 mb-3">
                {{ __('Permintaan dari pelanggan via WhatsApp yang belum berhasil diterapkan otomatis. Mohon diterapkan manual di modem, lalu tandai selesai.') }}
            </p>

            <div class="space-y-3">
                @foreach ($pending as $req)
                    <div class="border border-gray-200 rounded-md p-3 text-sm" wire:key="wifi-req-{{ $req->id }}">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="font-semibold text-gray-800">
                                {{ $req->action === 'password' ? __('Ganti Password WiFi') : __('Ganti Nama WiFi') }}
                            </span>
                            <span class="text-xs bg-gray-100 text-gray-600 rounded px-2 py-0.5">{{ $req->bandLabel() }}</span>
                            <span class="text-xs text-gray-400">{{ $req->created_at?->timezone('Asia/Jakarta')?->format('d/m/Y H:i') }}</span>
                        </div>

                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1">
                            <div>
                                <dt class="text-xs text-gray-500">{{ __('Pelanggan') }}</dt>
                                <dd class="text-gray-800">{{ $req->customer?->name ?? '-' }} <span class="text-gray-400">({{ $req->phone }})</span></dd>
                            </div>

                            @if ($req->action === 'ssid')
                                <div>
                                    <dt class="text-xs text-gray-500">{{ __('Nama WiFi (SSID) baru') }}</dt>
                                    <dd class="text-gray-800 font-mono">{{ $req->new_ssid ?? '-' }}</dd>
                                </div>
                            @else
                                <div>
                                    <dt class="text-xs text-gray-500">{{ __('Password baru') }}</dt>
                                    <dd class="text-gray-800 font-mono">
                                        @if ($canManage)
                                            {{ $req->new_secret ?? __('(sudah di-redact)') }}
                                        @else
                                            <span class="text-gray-400 italic">{{ __('tersembunyi — perlu izin kelola perangkat') }}</span>
                                        @endif
                                    </dd>
                                </div>
                            @endif

                            @if ($req->fail_reason)
                                <div class="sm:col-span-2">
                                    <dt class="text-xs text-gray-500">{{ __('Alasan gagal otomatis') }}</dt>
                                    <dd class="text-gray-600">{{ $req->fail_reason }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($canManage)
                            <div class="mt-3">
                                <button type="button"
                                    wire:click="markDone({{ $req->id }})"
                                    wire:confirm="{{ __('Tandai permintaan ini SELESAI? Password baru akan dihapus dari sistem.') }}"
                                    class="text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded px-3 py-1.5">
                                    {{ __('Tandai Selesai') }}
                                </button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
