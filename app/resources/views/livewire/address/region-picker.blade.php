<div class="space-y-2">
    {{-- Pencarian lompat ke kelurahan mana pun --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari kelurahan/desa (min. 3 huruf)…" class="block w-full rounded-md border-gray-300 text-sm">
        @if ($searchResults->isNotEmpty())
            <div class="absolute z-20 mt-1 w-full max-h-56 overflow-auto bg-white border border-gray-200 rounded-md shadow">
                @foreach ($searchResults as $r)
                    <button type="button" wire:click="selectSearchResult('{{ $r['code'] }}')" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-primary/10">
                        {{ $r['label'] }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
        <div>
            <label class="block text-xs text-gray-600">Provinsi</label>
            <select wire:model.live="provinceCode" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                <option value="">— Pilih —</option>
                @foreach ($provinces as $p)
                    <option value="{{ $p->code }}">{{ $p->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-600">Kabupaten/Kota</label>
            <select wire:model.live="regencyCode" @disabled($regencies->isEmpty()) class="mt-1 block w-full rounded-md border-gray-300 text-sm disabled:bg-gray-100">
                <option value="">— Pilih —</option>
                @foreach ($regencies as $r)
                    <option value="{{ $r->code }}">{{ $r->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-600">Kecamatan</label>
            <select wire:model.live="districtCode" @disabled($districts->isEmpty()) class="mt-1 block w-full rounded-md border-gray-300 text-sm disabled:bg-gray-100">
                <option value="">— Pilih —</option>
                @foreach ($districts as $d)
                    <option value="{{ $d->code }}">{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-gray-600">Kelurahan/Desa</label>
            <select wire:model.live="code" @disabled($villages->isEmpty()) class="mt-1 block w-full rounded-md border-gray-300 text-sm disabled:bg-gray-100">
                <option value="">— Pilih —</option>
                @foreach ($villages as $v)
                    <option value="{{ $v->code }}">{{ $v->name }}</option>
                @endforeach
            </select>
        </div>
    </div>
</div>
