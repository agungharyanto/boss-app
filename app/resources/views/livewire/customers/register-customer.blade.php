<div class="p-6 max-w-2xl mx-auto">
    <a href="{{ route('web.customers.index') }}" class="text-sm text-primary hover:underline">&larr; Kembali ke daftar pelanggan</a>

    <h1 class="text-2xl font-semibold text-gray-800 mt-2 mb-6">Registrasi Pelanggan Baru</h1>

    <form wire:submit="register" class="space-y-4">
        <div>
            <label class="block text-sm font-medium text-gray-700">Nama</label>
            <input type="text" wire:model="name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700">Nomor Telepon</label>
            <input type="text" wire:model="phone_number" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            @error('phone_number') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700">NIK</label>
            <input type="text" wire:model="nik" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            @error('nik') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700">Alamat (KTP)</label>
            <textarea wire:model="address" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
            @error('address') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        {{-- v0.10.6 — Alamat Pemasangan --}}
        <div class="rounded-md border border-gray-200 p-3 space-y-2">
            <div class="font-medium text-sm">Alamat Pemasangan</div>
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model.live="installSameAsKtp" class="rounded border-gray-300">
                Sama dengan alamat KTP
            </label>
            @unless ($installSameAsKtp)
                <div>
                    <label class="block text-xs text-gray-600">Alamat detail (jalan/RT/RW/patokan)</label>
                    <textarea wire:model="installAddressDetail" rows="2" class="mt-1 block w-full rounded-md border-gray-300 text-sm"></textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <label class="block text-xs text-gray-600">Desa/Kelurahan *</label>
                        <input type="text" list="install-village-suggest" wire:model="installVillage" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                        <datalist id="install-village-suggest">
                            @foreach ($villageSuggestions as $vs)<option value="{{ $vs }}">@endforeach
                        </datalist>
                        @error('installVillage') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600">Kecamatan</label>
                        <input type="text" wire:model="installDistrict" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-600">Kabupaten/Kota</label>
                        <input type="text" wire:model="installRegency" class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    </div>
                </div>
            @else
                <p class="text-xs text-gray-500">Desa/kecamatan/kabupaten pemasangan akan diisi otomatis dari alamat KTP (bisa dirapikan di Detail Pelanggan).</p>
            @endunless
        </div>

        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="block text-sm font-medium text-gray-700">Latitude</label>
                <input type="text" wire:model="latitude" placeholder="-6.200000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('latitude') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">Longitude</label>
                <input type="text" wire:model="longitude" placeholder="106.816666" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                @error('longitude') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        </div>
        <p class="text-xs text-gray-500 -mt-2">Input manual dulu — peta interaktif menyusul.</p>

        <div>
            <label class="block text-sm font-medium text-gray-700">Paket <span class="text-red-600">*</span></label>
            <select wire:model.live="ppp_package_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                <option value="">— Pilih paket —</option>
                @foreach ($availablePackages as $package)
                    <option value="{{ $package->id }}">{{ $package->name }}</option>
                @endforeach
            </select>
            @error('ppp_package_id') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            @if ($availablePackages->isEmpty())
                <p class="text-xs text-gray-500 mt-1">Belum ada Profil PPP aktif — buat dulu di Billing &amp; Finance &rarr; Profil Paket &rarr; Profil PPP.</p>
            @endif
            <p class="text-xs text-gray-500 mt-1">Registrasi langsung membuat Subscription + Work Order untuk paket ini.</p>
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700">Janji Kunjungan <span class="text-gray-400 font-normal">(opsional)</span></label>
            <input type="datetime-local" wire:model="scheduledVisitAt" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
            <p class="text-xs text-gray-500 mt-1">Kosongkan kalau Work Order boleh langsung keluar segera, tanpa janji kunjungan spesifik.</p>
            @error('scheduledVisitAt') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-gray-700">Referrer</label>

            @if ($linkedReferrer)
                <input type="text" value="{{ $linkedReferrer->name }} ({{ $linkedReferrer->type->label() }})" disabled
                    class="mt-1 block w-full rounded-md border-gray-300 bg-gray-100 text-gray-500 shadow-sm">
                <p class="text-xs text-gray-500 mt-1">Otomatis terisi sesuai akun Anda yang login.</p>
            @else
                <select wire:model.live="selectedReferrerId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <option value="">Tidak ada referral</option>
                    @foreach ($availableReferrers as $referrer)
                        <option value="{{ $referrer->id }}">{{ $referrer->name }} ({{ $referrer->type->label() }})</option>
                    @endforeach
                </select>
                @error('selectedReferrerId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            @endif
        </div>

        @if ($showSchemeField)
            <div>
                <label class="block text-sm font-medium text-gray-700">Skema Komisi</label>
                <select wire:model="commissionScheme" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <option value="">— Tidak ditentukan —</option>
                    @foreach ($schemeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-500 mt-1">Menentukan nominal komisi dari rate paket. Kosongkan kalau belum mau ditentukan.</p>
                @error('commissionScheme') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            </div>
        @endif

        <div class="border-t border-gray-200 pt-4 mt-2"
             x-data="{
                 ownership: @entangle('deviceOwnership').live,
                 setupFee: @entangle('setupFee').live,
                 rent: @entangle('deviceMonthlyRent').live,
                 purchase: @entangle('devicePurchasePrice').live,
                 rp(n) { return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID'); }
             }">
            <h3 class="text-sm font-semibold text-gray-800 mb-3">Biaya &amp; Perangkat</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model="taxBillable" class="rounded border-gray-300">
                        <span class="text-sm font-medium text-gray-700">Tagihkan PPN</span>
                    </label>
                    <p class="text-xs text-gray-500 mt-1">PPN mengikuti profil pajak tenant. Default tidak ditagihkan.</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Biaya Instalasi (Rp)</label>
                    <input type="number" min="0" step="1000" wire:model="setupFee" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <p class="text-xs text-gray-500 mt-1" x-text="rp(setupFee)"></p>
                    @error('setupFee') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Status Perangkat</label>
                    <div class="mt-2 flex gap-4">
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" value="loaned" wire:model.live="deviceOwnership" class="border-gray-300">
                            <span class="text-sm text-gray-700">Dipinjamkan</span>
                        </label>
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" value="purchased" wire:model.live="deviceOwnership" class="border-gray-300">
                            <span class="text-sm text-gray-700">Dibeli</span>
                        </label>
                    </div>
                    @error('deviceOwnership') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div x-show="ownership === 'loaned'">
                    <label class="block text-sm font-medium text-gray-700">Sewa Perangkat (Rp/bulan)</label>
                    <input type="number" min="0" step="1000" wire:model="deviceMonthlyRent" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <p class="text-xs text-gray-500 mt-1"><span x-text="rp(rent)"></span> &middot; 0 = gratis (dipinjamkan)</p>
                    @error('deviceMonthlyRent') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div x-show="ownership === 'purchased'">
                    <label class="block text-sm font-medium text-gray-700">Harga Perangkat (Rp)</label>
                    <input type="number" min="0" step="1000" wire:model="devicePurchasePrice" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <p class="text-xs text-gray-500 mt-1" x-text="rp(purchase)"></p>
                    @error('devicePurchasePrice') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" wire:model="paidInField" class="rounded border-gray-300">
                        <span class="text-sm text-gray-700">Biaya sekali bayar sudah dibayar di lapangan</span>
                    </label>
                    <p class="text-xs text-gray-500 mt-1">Berlaku untuk Biaya Instalasi &amp; Harga Perangkat. Rincian tetap disimpan.</p>
                </div>
            </div>
        </div>

        <button type="submit" class="px-4 py-2 bg-primary text-white rounded-md hover:opacity-90">
            Daftarkan Pelanggan
        </button>
    </form>
</div>
