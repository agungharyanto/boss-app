<div class="p-4 sm:p-6 max-w-4xl mx-auto">
    <h1 class="text-xl font-semibold text-[color:var(--color-text,#111827)] mb-2">Seragamkan Alamat Pelanggan</h1>
    <p class="text-sm text-gray-500 mb-4">Petakan nama desa hasil parse alamat lama ke kelurahan resmi (kode Kemendagri), lalu terapkan ke semua pelanggan dengan nama desa yang sama. Alamat KTP teks lama tidak diubah.</p>

    @if (session('std-ok'))
        <div class="mb-3 rounded-md bg-green-50 text-green-800 px-3 py-2 text-sm">{{ session('std-ok') }}</div>
    @endif

    <label class="inline-flex items-center gap-2 text-sm mb-3">
        <input type="checkbox" wire:model="markReviewed" class="rounded border-gray-300">
        Sekaligus tandai "sudah dicek" (lepas status perlu dicek)
    </label>

    <div class="rounded-lg border border-gray-200 bg-white divide-y">
        @forelse ($values as $v)
            <div class="p-3" wire:key="val-{{ $v->normalized }}">
                <div class="flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="font-medium text-sm">{{ $v->sample_text ?: $v->normalized }} <span class="text-xs text-gray-500">· {{ $v->customers }} pelanggan</span></div>
                        <div class="text-xs text-gray-400">contoh: {{ $v->sample_name }}</div>
                    </div>
                    <button type="button" wire:click="openSearch('{{ $v->normalized }}')" class="shrink-0 text-sm text-primary hover:underline">Pilih kelurahan…</button>
                </div>

                {{-- Saran otomatis --}}
                @if (! empty($v->suggestions))
                    <div class="mt-2 flex flex-wrap gap-1">
                        <span class="text-xs text-gray-500 self-center">Saran:</span>
                        @foreach ($v->suggestions as $s)
                            <button type="button" wire:click="apply('{{ $v->normalized }}', '{{ $s['code'] }}')" class="text-xs px-2 py-0.5 border border-primary/40 text-primary rounded hover:bg-primary/10">{{ $s['label'] }}</button>
                        @endforeach
                    </div>
                @endif

                {{-- Pencarian manual (hanya untuk nilai aktif) --}}
                @if ($activeNormalized === $v->normalized)
                    <div class="mt-2 relative">
                        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari kelurahan resmi…" class="w-full border-gray-300 rounded-md text-sm">
                        @if ($searchResults->isNotEmpty())
                            <div class="absolute z-20 mt-1 w-full max-h-56 overflow-auto bg-white border border-gray-200 rounded-md shadow">
                                @foreach ($searchResults as $r)
                                    <button type="button" wire:click="apply('{{ $v->normalized }}', '{{ $r['code'] }}')" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-primary/10">{{ $r['label'] }}</button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <div class="p-4 text-sm text-gray-400">Tidak ada nilai desa parse lama yang belum dipetakan. 🎉</div>
        @endforelse
    </div>

    @if ($withoutVillageCount > 0)
        <p class="text-sm text-gray-500 mt-4">{{ $withoutVillageCount }} pelanggan tidak punya desa hasil parse sama sekali — isi manual lewat Detail Pelanggan (filter "Alamat perlu dicek" di Daftar Pelanggan).</p>
    @endif
</div>
