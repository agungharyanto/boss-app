{{-- v0.10.6 (revisi) — pemilih kelurahan area kerja teknisi.
     Param: $selectedProp (nama properti array wire:model), $editing (bool). --}}
<div class="space-y-2">
    <label class="block text-sm font-medium text-gray-700">{{ __('Wilayah Kerja (Kelurahan)') }}</label>

    {{-- Pencarian tambah kelurahan lain --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.300ms="villageSearch" placeholder="Cari & tambah kelurahan lain…" class="block w-full rounded-md border-gray-300 text-sm">
        @if ($villageSearchResults->isNotEmpty())
            <div class="absolute z-20 mt-1 w-full max-h-48 overflow-auto bg-white border border-gray-200 rounded-md shadow">
                @foreach ($villageSearchResults as $r)
                    <button type="button" wire:click="addVillage('{{ $r['code'] }}', {{ $editing ? 'true' : 'false' }})" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-primary/10">{{ $r['label'] }}</button>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Centang massal via Wilayah Layanan --}}
    @if (! empty($serviceRegionGroups))
        <div class="flex flex-wrap gap-1">
            <span class="text-xs text-gray-500 self-center">Centang grup:</span>
            @foreach ($serviceRegionGroups as $g)
                @if (! empty($g['codes']))
                    <button type="button" wire:click="addRegionVillages({{ $g['id'] }}, {{ $editing ? 'true' : 'false' }})" class="text-xs px-2 py-0.5 border border-primary/40 text-primary rounded hover:bg-primary/10">+ {{ $g['name'] }}</button>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Checkbox dikelompokkan per kecamatan --}}
    @forelse ($villageGroups as $districtCode => $group)
        <div class="border border-gray-200 rounded-md p-2" wire:key="vg-{{ $editing ? 'e' : 'c' }}-{{ $districtCode }}">
            <div class="text-xs font-medium text-gray-600 mb-1">{{ $group['district_label'] }}</div>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-1">
                @foreach ($group['villages'] as $v)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" value="{{ $v['code'] }}" wire:model="{{ $selectedProp }}" class="rounded border-gray-300">
                        {{ $v['name'] }}
                    </label>
                @endforeach
            </div>
        </div>
    @empty
        <p class="text-xs text-gray-500">Belum ada kelurahan pemasangan pelanggan. Pakai pencarian di atas untuk menambah, atau seragamkan alamat pelanggan dulu.</p>
    @endforelse
</div>
