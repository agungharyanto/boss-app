<div class="p-4 sm:p-6 max-w-5xl mx-auto">
    <h1 class="text-xl font-semibold text-[color:var(--color-text,#111827)] mb-4">Wilayah Layanan</h1>

    @if (session('sr-ok'))
        <div class="mb-3 rounded-md bg-green-50 text-green-800 px-3 py-2 text-sm">{{ session('sr-ok') }}</div>
    @endif

    <p class="text-sm text-gray-500 mb-4">Kelompokkan desa/kelurahan ke Wilayah Layanan. Satu desa hanya boleh milik satu wilayah. Dipakai untuk menentukan wilayah pelanggan (dan nanti @mention teknisi wilayah di tiket gangguan).</p>

    <div class="grid md:grid-cols-2 gap-4">
        {{-- Daftar wilayah --}}
        <div class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="font-semibold mb-2">Daftar Wilayah</h2>
            <div class="flex gap-2 mb-3">
                <input type="text" wire:model="newRegionName" wire:keydown.enter="addRegion" placeholder="Nama wilayah baru" class="flex-1 border-gray-300 rounded-md text-sm">
                <button type="button" wire:click="addRegion" class="px-3 py-1 bg-primary text-white rounded-md text-sm">Tambah</button>
            </div>
            @error('newRegionName')<p class="text-xs text-red-600 mb-2">{{ $message }}</p>@enderror

            <div class="space-y-1">
                @forelse ($regions as $r)
                    <div class="border rounded-md p-2 {{ $selected && $selected->id === $r->id ? 'border-primary' : 'border-gray-200' }}" wire:key="reg-{{ $r->id }}">
                        @if ($editingRegionId === $r->id)
                            <div class="flex gap-2">
                                <input type="text" wire:model="editingRegionName" class="flex-1 border-gray-300 rounded-md text-sm">
                                <button type="button" wire:click="saveRename" class="text-xs px-2 py-1 bg-primary text-white rounded">Simpan</button>
                                <button type="button" wire:click="$set('editingRegionId', null)" class="text-xs px-2 py-1 border rounded">Batal</button>
                            </div>
                            @error('editingRegionName')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        @else
                            <div class="flex items-center justify-between gap-2">
                                <button type="button" wire:click="selectRegion({{ $r->id }})" class="text-sm font-medium text-left flex-1 hover:text-primary">
                                    {{ $r->name }}
                                    <span class="text-xs text-gray-500">· {{ $r->villages->count() }} desa · {{ $r->customer_count }} pelanggan</span>
                                </button>
                                <button type="button" wire:click="startRename({{ $r->id }})" class="text-xs text-gray-500 hover:underline">Ubah</button>
                                <button type="button" wire:click="deleteRegion({{ $r->id }})" wire:confirm="Hapus wilayah {{ $r->name }} beserta pemetaan desanya?" class="text-xs text-red-600 hover:underline">Hapus</button>
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-400">Belum ada wilayah.</p>
                @endforelse
            </div>
        </div>

        {{-- Kelola desa wilayah terpilih --}}
        <div class="rounded-lg border border-gray-200 bg-white p-4">
            @if ($selected)
                <h2 class="font-semibold mb-2">Desa di "{{ $selected->name }}"</h2>
                <div class="mb-3">
                    <textarea wire:model="villageRaw" rows="3" placeholder="Tempel daftar desa (pisah koma atau baris)" class="w-full border-gray-300 rounded-md text-sm"></textarea>
                    <div class="flex gap-2 mt-2">
                        <input type="text" wire:model="villageDistrict" placeholder="Kecamatan (opsional)" class="flex-1 border-gray-300 rounded-md text-sm">
                        <button type="button" wire:click="addVillages" class="px-3 py-1 bg-primary text-white rounded-md text-sm">Tambah Desa</button>
                    </div>
                </div>
                <div class="space-y-0.5 max-h-72 overflow-auto">
                    @forelse ($selected->villages->sortBy('village_name') as $v)
                        <div class="text-sm flex items-center justify-between gap-2 border-b border-gray-50 pb-1" wire:key="vil-{{ $v->id }}">
                            <span>{{ $v->village_name }}@if($v->district_name) <span class="text-xs text-gray-400">· {{ $v->district_name }}</span>@endif</span>
                            <button type="button" wire:click="removeVillage({{ $v->id }})" class="text-xs text-red-600 hover:underline">Hapus</button>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400">Belum ada desa di wilayah ini.</p>
                    @endforelse
                </div>
            @else
                <p class="text-sm text-gray-400">Pilih wilayah di kiri untuk mengelola desanya.</p>
            @endif
        </div>
    </div>

    {{-- Desa pemasangan belum terpetakan --}}
    <div class="rounded-lg border border-gray-200 bg-white p-4 mt-4">
        <h2 class="font-semibold mb-2">Desa Pemasangan Belum Terpetakan ({{ $unmapped->count() }})</h2>
        <p class="text-xs text-gray-500 mb-2">Desa dari alamat pemasangan pelanggan yang belum masuk Wilayah Layanan mana pun. Pilih wilayah di atas lalu tempel nama desa untuk memetakannya.</p>
        @if ($unmapped->isEmpty())
            <p class="text-sm text-gray-400">Semua desa pemasangan sudah terpetakan.</p>
        @else
            <div class="grid sm:grid-cols-2 gap-x-6 gap-y-0.5 max-h-72 overflow-auto">
                @foreach ($unmapped as $u)
                    <div class="text-sm flex items-center justify-between gap-2" wire:key="unm-{{ $u->village }}">
                        <span class="truncate">{{ $u->sample }}</span>
                        <span class="shrink-0 text-xs text-gray-500">{{ $u->customers }} plg</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
