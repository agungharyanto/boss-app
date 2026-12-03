{{--
    v0.16.0 Core Network Infrastructure Management, Langkah 3.
    v0.16.1 Revisi 3 A — code/name are now editable here (were read-only);
    total_ports stays the v0.5.0 API's job.
--}}
<div class="p-6 max-w-3xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold text-gray-800">{{ __('Edit Data Topologi ODP') }}: {{ $code }}</h1>
        <a href="{{ route('web.odps.detail', $odpId) }}" class="text-sm text-primary hover:underline">{{ __('Lihat Detail Topologi') }}</a>
    </div>

    {{-- v0.16.0 Langkah 4 — Google Maps direction link, functional addition only. --}}
    @if ($latitude !== null && $longitude !== null)
        <p class="text-sm text-gray-500 mb-4">
            <a href="https://www.google.com/maps/dir/?api=1&destination={{ $latitude }},{{ $longitude }}" target="_blank" rel="noopener" class="text-primary hover:underline">
                {{ __('Buka arah di Google Maps') }} ({{ $latitude }}, {{ $longitude }})
            </a>
        </p>
    @endif

    @if (session('status'))
        <div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-800 text-sm rounded-md">
            {{ session('status') }}
        </div>
    @endif

    <div class="p-4 border border-gray-200 rounded-md bg-gray-50 space-y-4 mb-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('Kode ODP') }} <span class="text-red-600">*</span></label>
                <input type="text" wire:model="code" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm" placeholder="ODP-XXXX">
                @error('code') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('Nama ODP') }} <span class="text-red-600">*</span></label>
                <input type="text" wire:model="name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm" placeholder="{{ __('Patokan Lokasi') }}">
                @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        </div>
        <p class="text-xs text-gray-500">
            {{ __('Jumlah port ODP (total_ports) tetap dikelola lewat alur registrasi ODP v0.5.0, bukan di halaman ini.') }}
        </p>

        <div>
            <label class="block text-sm font-medium text-gray-700">{{ __('Titik Induk (Parent)') }}</label>
            <select wire:model="parentId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                <option value="">{{ __('-- Tidak ada --') }}</option>
                @foreach ($parentOptions as $option)
                    <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
            @error('parentId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('Redaman Masuk (loss in, dB)') }}</label>
                <input type="text" wire:model="lossInDb" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('lossInDb') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">{{ __('Redaman Keluar (loss out, dB)') }}</label>
                <input type="text" wire:model="lossOutDb" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('lossOutDb') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        </div>

        <button wire:click="save" wire:loading.attr="disabled" wire:target="save" class="px-4 py-2 bg-primary text-white rounded-md hover:opacity-90 disabled:opacity-50">
            <span wire:loading.remove wire:target="save">{{ __('Simpan') }}</span>
            <span wire:loading wire:target="save">{{ __('Menyimpan…') }}</span>
        </button>
    </div>

    {{-- v0.16.0 Langkah 5 — Splitter (ODP selalu titik splitting). --}}
    <div class="p-4 border border-gray-200 rounded-md bg-gray-50 space-y-4 mb-6">
        <h2 class="text-sm font-semibold text-gray-700">{{ __('Splitter') }}</h2>
        <p class="text-xs text-gray-500">
            {{ __('Opsional. Isi rasio untuk memasang splitter pada ODP ini. Rasio bebas diketik — daftar hanya saran umum.') }}
        </p>

        @if ($splitters->isNotEmpty())
            <ul class="divide-y divide-gray-200 border border-gray-200 rounded-md bg-white text-sm">
                @foreach ($splitters as $splitter)
                    <li class="flex items-center justify-between px-3 py-2">
                        <span>{{ __('Splitter') }} {{ $splitter->ratio }}@if ($splitter->model) <span class="text-gray-500">— {{ $splitter->model }}</span>@endif</span>
                        <button type="button" wire:click="deleteSplitter({{ $splitter->id }})" wire:confirm="{{ __('Hapus splitter ini?') }}" class="text-red-600 hover:underline">{{ __('Hapus') }}</button>
                    </li>
                @endforeach
            </ul>
        @endif

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label for="odp-splitter-ratio" class="block text-sm font-medium text-gray-700">{{ __('Rasio') }}</label>
                <input id="odp-splitter-ratio" type="text" list="odp-splitter-ratio-suggestions" wire:model="splitterRatio" placeholder="1:8" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                <datalist id="odp-splitter-ratio-suggestions">
                    @foreach ($ratioSuggestions as $ratio)
                        <option value="{{ $ratio }}"></option>
                    @endforeach
                </datalist>
                @error('splitterRatio') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label for="odp-splitter-model" class="block text-sm font-medium text-gray-700">{{ __('Model') }}</label>
                <input id="odp-splitter-model" type="text" wire:model="splitterModel" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('splitterModel') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        </div>
    </div>

    @livewire('network.gps-photo-capture', ['ownerType' => \App\Models\Odp::class, 'ownerId' => $odpId])

    {{-- v0.10.1 Outage Engine — ikat/lepas port ODP ↔ pelanggan. --}}
    @livewire('network.odp-port-binding-panel', ['odpId' => $odpId], key('odp-port-panel-'.$odpId))
</div>
