<div class="p-6 max-w-4xl mx-auto space-y-6">
    <a href="{{ route('web.customers.index') }}" class="text-sm text-primary hover:underline">&larr; Kembali ke daftar pelanggan</a>

    {{-- Profil --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h1 class="text-xl font-semibold text-gray-800">{{ $customer->name }}</h1>
                <p class="text-sm text-gray-500 font-mono">{{ $customer->cid ?? '— (CID belum tersedia)' }}</p>
            </div>
            <span class="px-2 py-1 text-xs rounded-full bg-gray-100">{{ $customer->status->label() }}</span>
        </div>

        @if ($editingProfile)
            <form wire:submit="updateProfile" class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Nama</label>
                    <input type="text" wire:model="name" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('name') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Alamat</label>
                    <textarea wire:model="address" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                    @error('address') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Nomor Telepon Utama</label>
                    <input type="text" wire:model="phone_number" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('phone_number') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" wire:model="tax_billable" class="mt-0.5 rounded border-gray-300">
                        <span>
                            <span class="font-medium text-gray-700">PPN ditagihkan ke pelanggan</span>
                            <span class="block text-xs text-gray-500">
                                Dicentang: harga paket dianggap DPP, PPN dihitung di atasnya pada invoice.
                                Tidak dicentang: PPN 0 (invoice tetap menampilkan keterangan "PPN 0%").
                            </span>
                        </span>
                    </label>
                    @error('tax_billable') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Simpan</button>
                    <button type="button" wire:click="$set('editingProfile', false)" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">Batal</button>
                </div>
            </form>
        @else
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <dt class="text-gray-500">Alamat</dt>
                <dd class="text-gray-800">{{ $customer->address }}</dd>
                <dt class="text-gray-500">Telepon</dt>
                <dd class="text-gray-800">{{ $customer->phone_number }}</dd>
                <dt class="text-gray-500">PPN ditagihkan</dt>
                <dd class="text-gray-800">{{ $customer->tax_billable ? 'Ya' : 'Tidak (PPN 0%)' }}</dd>
            </dl>

            @if ($canManage)
                <button wire:click="startEditingProfile" class="mt-3 text-sm text-primary hover:underline">
                    Edit profil
                </button>
            @endif
        @endif

        {{-- v0.10.6 (revisi) — Alamat (kelurahan resmi) --}}
        <div class="mt-4 border-t pt-3">
            <div class="flex items-center justify-between mb-1">
                <div class="font-medium text-sm">Alamat</div>
                @if ($customer->install_address_needs_review)
                    <span class="text-xs px-2 py-0.5 rounded bg-amber-100 text-amber-800">perlu dicek</span>
                @endif
            </div>
            @if ($editingInstall)
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs text-gray-600 mb-1">Wilayah KTP (resmi)</label>
                        <livewire:address.region-picker wire:model.live="ktpVillageCode" :key="'cs-ktp-'.$customer->id" />
                        @error('ktpVillageCode') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model.live="installSameAsKtp" class="rounded border-gray-300"> Alamat pemasangan sama dengan KTP
                    </label>
                    @unless ($installSameAsKtp)
                        <textarea wire:model="installAddressDetail" rows="2" placeholder="Alamat lengkap pemasangan (jalan/RT/RW/patokan)" class="block w-full rounded-md border-gray-300 text-sm"></textarea>
                        <div>
                            <label class="block text-xs text-gray-600 mb-1">Wilayah pemasangan (resmi)</label>
                            <livewire:address.region-picker wire:model.live="installVillageCode" :key="'cs-inst-'.$customer->id" />
                            @error('installVillageCode') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                        </div>
                    @endunless
                    <div class="flex gap-2">
                        <button wire:click="updateInstallAddress" class="px-3 py-1 bg-primary text-white rounded-md text-sm">Simpan</button>
                        <button wire:click="$set('editingInstall', false)" class="px-3 py-1 bg-gray-200 rounded-md text-sm">Batal</button>
                    </div>
                </div>
            @else
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    <dt class="text-gray-500">Kelurahan KTP</dt>
                    <dd class="text-gray-800">{{ $ktpVillageLabel ?? '—' }}</dd>
                    <dt class="text-gray-500">Pemasangan</dt>
                    <dd class="text-gray-800">{{ $customer->install_same_as_ktp ? 'Sama dengan KTP' : 'Berbeda dari KTP' }}</dd>
                    @unless ($customer->install_same_as_ktp)
                        <dt class="text-gray-500">Detail pemasangan</dt>
                        <dd class="text-gray-800">{{ $customer->install_address_detail ?: '—' }}</dd>
                    @endunless
                    <dt class="text-gray-500">Kelurahan pemasangan</dt>
                    <dd class="text-gray-800">{{ $installVillageLabel ?? 'Belum di-set (perlu diseragamkan)' }}</dd>
                    <dt class="text-gray-500">Wilayah Layanan</dt>
                    <dd class="text-gray-800">{{ $resolvedRegion?->name ?? 'Tidak diketahui' }}</dd>
                </dl>
                @if ($canManage)
                    <button wire:click="startEditingInstall" class="mt-2 text-sm text-primary hover:underline">Edit alamat</button>
                @endif
            @endif
        </div>
    </div>

    {{-- Notifikasi Otomatis WA (v0.28.1 T1 — opt-out per pelanggan) --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <div class="flex items-center justify-between mb-2">
            <h2 class="text-sm font-semibold text-gray-700">Notifikasi Otomatis WhatsApp</h2>
            @if ($customer->auto_notify_opt_out)
                <span class="px-2 py-1 text-xs rounded-full bg-red-100 text-red-700 font-medium">Opt-out</span>
            @else
                <span class="px-2 py-1 text-xs rounded-full bg-green-100 text-green-700 font-medium">Menerima</span>
            @endif
        </div>

        <p class="text-sm text-gray-600">
            @if ($customer->auto_notify_opt_out)
                Pelanggan ini <span class="font-semibold text-red-700">OPT-OUT</span> — tidak menerima notifikasi
                WhatsApp otomatis apa pun (tagihan terbit, pengingat jatuh tempo, suspend, registrasi).
                Kirim MANUAL oleh admin tetap bisa.
            @else
                Pelanggan ini menerima notifikasi WhatsApp otomatis (bila saklar tenant & template aktif).
            @endif
        </p>

        @if ($canManage)
            <button wire:click="openOptOutModal" class="mt-3 text-sm {{ $customer->auto_notify_opt_out ? 'text-green-700' : 'text-red-600' }} hover:underline">
                {{ $customer->auto_notify_opt_out ? 'Aktifkan lagi notifikasi otomatis (Opt-in)' : 'Berhentikan notifikasi otomatis (Opt-out)' }}
            </button>
        @endif

        @if ($optOutLogs->isNotEmpty())
            <div class="mt-3 border-t border-gray-100 pt-3">
                <p class="text-xs font-medium text-gray-500 mb-1">Riwayat</p>
                <ul class="space-y-1 text-xs text-gray-600">
                    @foreach ($optOutLogs as $log)
                        <li class="flex flex-wrap gap-x-2">
                            <span class="text-gray-400 font-mono">{{ $log->created_at?->translatedFormat('d M Y H:i') }}</span>
                            <span class="font-medium {{ $log->action === \App\Enums\CustomerOptOutAction::OptedOut ? 'text-red-600' : 'text-green-700' }}">{{ $log->action->label() }}</span>
                            <span class="text-gray-500">oleh {{ $log->user?->name ?? 'sistem' }}</span>
                            <span class="w-full text-gray-500">Alasan: {{ $log->reason }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    {{-- Paket & Referral (v0.9.4 — link komisi saja, TIDAK terkait billing/subscriptions) --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Paket &amp; Referral</h2>

        @if ($editingCommission)
            <form wire:submit="updateCommissionAttribution" class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Paket</label>
                    <select wire:model.live="editPppPackageId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">— Tidak ada paket —</option>
                        @foreach ($availablePackages as $package)
                            <option value="{{ $package->id }}">{{ $package->name }}</option>
                        @endforeach
                    </select>
                    @error('editPppPackageId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Referrer</label>
                    @if ($referrerLocked)
                        @if ($customer->referral_locked && ! $currentReferrer)
                            {{-- v0.22.7 — staff-Referrer yang mereferensikan pelanggan
                                 ini sudah dihapus (StaffService::delete()) —
                                 referral genuinely dikosongkan, jejak namanya
                                 disimpan, tidak bisa dipindahtangankan ke referrer
                                 lain sama sekali. --}}
                            <input type="text" disabled
                                value="(kosong) — sebelumnya oleh {{ $customer->locked_former_referrer_name }}"
                                class="mt-1 block w-full rounded-md border-gray-300 bg-gray-100 text-gray-400 italic shadow-sm">
                            <p class="text-xs text-gray-500 mt-1">Referral terkunci karena staff resign — tidak bisa dipindahtangankan.</p>
                        @else
                            <input type="text" disabled
                                value="{{ $currentReferrer ? $currentReferrer->name.' ('.$currentReferrer->type->label().')' : '—' }}"
                                class="mt-1 block w-full rounded-md border-gray-300 bg-gray-100 text-gray-500 shadow-sm">
                            <p class="text-xs text-gray-500 mt-1">Referrer terkunci setelah diisi — tidak bisa diganti/dihapus dari sini. Hanya paket yang bisa diubah.</p>
                        @endif
                    @else
                        <select wire:model.live="editReferrerId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">Tidak ada referral</option>
                            @foreach ($availableReferrers as $referrer)
                                <option value="{{ $referrer->id }}">{{ $referrer->name }} ({{ $referrer->type->label() }})</option>
                            @endforeach
                        </select>
                        @error('editReferrerId') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    @endif
                </div>

                @if ($showCommissionSchemeField)
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Skema Komisi</label>
                        <select wire:model="editCommissionScheme" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">— Tidak ditentukan —</option>
                            @foreach ($commissionSchemeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="text-xs text-gray-500 mt-1">Hanya dipakai kalau referrer baru di-set untuk pelanggan yang sebelumnya belum punya referrer.</p>
                    </div>
                @endif

                <div class="flex gap-2">
                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Simpan</button>
                    <button type="button" wire:click="cancelEditingCommission" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">Batal</button>
                </div>
            </form>
        @else
            <dl class="grid grid-cols-2 gap-2 text-sm">
                <dt class="text-gray-500">Paket</dt>
                <dd class="text-gray-800">{{ $currentPppPackage?->name ?? '—' }}</dd>
                <dt class="text-gray-500">Referrer</dt>
                <dd class="text-gray-800">
                    @if ($customer->referral_locked && ! $currentReferrer)
                        <span class="text-gray-400 italic">Referral: (kosong) — sebelumnya oleh {{ $customer->locked_former_referrer_name }}, terkunci karena staff resign, tidak bisa dipindahtangankan</span>
                    @else
                        {{ $currentReferrer ? $currentReferrer->name.' ('.$currentReferrer->type->label().')' : 'Tidak ada referral' }}
                    @endif
                </dd>
            </dl>

            @if ($canManage)
                <button wire:click="startEditingCommission" class="mt-3 text-sm text-primary hover:underline">
                    Edit paket &amp; referral
                </button>
            @endif
        @endif
    </div>

    {{-- v0.10.1 Outage Engine — kartu Koneksi (status link + port ODP). --}}
    @can('outage.view')
        <div class="mb-4">
            @livewire('network.customer-connection-card', ['customer' => $customer], key('conn-'.$customer->id))
        </div>
    @endcan

    {{-- Biaya & Perangkat (v0.27.1 — per langganan: tax_billable + sewa +
         subscription_charges instalasi/pembelian perangkat) --}}
    <div class="bg-white rounded-lg shadow p-4">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Biaya &amp; Perangkat</h2>

        @if (! $hasFeeSubscription)
            <p class="text-sm text-gray-500">Pelanggan ini belum punya langganan — biaya &amp; perangkat dikelola saat langganan dibuat.</p>
        @elseif ($editingFees)
            <form wire:submit="updateFees" class="space-y-3"
                  x-data="{
                      ownership: @entangle('feeDeviceOwnership').live,
                      rp(n) { return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID'); }
                  }">
                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" wire:model="feeTaxBillable" class="rounded border-gray-300">
                    <span class="text-sm font-medium text-gray-700">Tagihkan PPN</span>
                </label>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Biaya Instalasi (Rp)</label>
                    @if ($feeSummary['setup_fee']['editable'])
                        <input type="number" min="0" step="1000" wire:model="feeSetupFee" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        @error('feeSetupFee') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    @else
                        <p class="mt-1 text-sm text-gray-600">Rp {{ number_format($feeSummary['setup_fee']['amount'], 0, ',', '.') }} — sudah masuk invoice #{{ $feeSummary['setup_fee']['invoice_id'] }} (tidak bisa diubah)</p>
                    @endif
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700">Status Perangkat</label>
                    <div class="mt-2 flex gap-4">
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" value="loaned" wire:model.live="feeDeviceOwnership" class="border-gray-300">
                            <span class="text-sm text-gray-700">Dipinjamkan</span>
                        </label>
                        <label class="inline-flex items-center gap-2">
                            <input type="radio" value="purchased" wire:model.live="feeDeviceOwnership" class="border-gray-300">
                            <span class="text-sm text-gray-700">Dibeli</span>
                        </label>
                    </div>
                    @error('feeDeviceOwnership') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div x-show="ownership === 'loaned'">
                    <label class="block text-sm font-medium text-gray-700">Sewa Perangkat (Rp/bulan)</label>
                    <input type="number" min="0" step="1000" wire:model="feeDeviceMonthlyRent" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    <p class="text-xs text-gray-500 mt-1">0 = gratis (dipinjamkan)</p>
                    @error('feeDeviceMonthlyRent') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>

                <div x-show="ownership === 'purchased'">
                    <label class="block text-sm font-medium text-gray-700">Harga Perangkat (Rp)</label>
                    @if ($feeSummary['device_purchase']['editable'])
                        <input type="number" min="0" step="1000" wire:model="feeDevicePurchasePrice" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        @error('feeDevicePurchasePrice') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    @else
                        <p class="mt-1 text-sm text-gray-600">Rp {{ number_format($feeSummary['device_purchase']['amount'], 0, ',', '.') }} — sudah masuk invoice #{{ $feeSummary['device_purchase']['invoice_id'] }} (tidak bisa diubah)</p>
                    @endif
                </div>

                <label class="inline-flex items-center gap-2">
                    <input type="checkbox" wire:model="feePaidInField" class="rounded border-gray-300">
                    <span class="text-sm text-gray-700">Biaya sekali bayar sudah dibayar di lapangan</span>
                </label>

                <div class="flex gap-2 pt-1">
                    <button type="submit" class="px-4 py-2 bg-primary text-white rounded-md hover:opacity-90">Simpan</button>
                    <button type="button" wire:click="cancelEditingFees" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">Batal</button>
                </div>
            </form>
        @else
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 text-sm">
                <div>
                    <dt class="text-gray-500">Tagihkan PPN</dt>
                    <dd class="text-gray-900">{{ $feeSummary['tax_billable'] ? 'Ya' : 'Tidak' }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500">Biaya Instalasi</dt>
                    <dd class="text-gray-900">
                        @if ($feeSummary['setup_fee']['amount'] > 0 && $feeSummary['setup_fee']['status'] !== 'cancelled')
                            Rp {{ number_format($feeSummary['setup_fee']['amount'], 0, ',', '.') }}
                            <span class="text-xs text-gray-500">({{ $feeSummary['setup_fee']['status_label'] }}@if ($feeSummary['setup_fee']['invoice_id']) · #{{ $feeSummary['setup_fee']['invoice_id'] }}@endif)</span>
                        @else
                            Gratis
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-gray-500">Status Perangkat</dt>
                    <dd class="text-gray-900">{{ $feeSummary['device_ownership_label'] }}</dd>
                </div>
                <div>
                    <dt class="text-gray-500">Biaya Perangkat</dt>
                    <dd class="text-gray-900">
                        @if ($feeSummary['device_ownership'] === 'loaned')
                            @if ($feeSummary['device_monthly_rent'] > 0)
                                Rp {{ number_format($feeSummary['device_monthly_rent'], 0, ',', '.') }} / bulan (sewa)
                            @else
                                Gratis (dipinjamkan)
                            @endif
                        @else
                            @if ($feeSummary['device_purchase']['amount'] > 0 && $feeSummary['device_purchase']['status'] !== 'cancelled')
                                Rp {{ number_format($feeSummary['device_purchase']['amount'], 0, ',', '.') }}
                                <span class="text-xs text-gray-500">({{ $feeSummary['device_purchase']['status_label'] }}@if ($feeSummary['device_purchase']['invoice_id']) · #{{ $feeSummary['device_purchase']['invoice_id'] }}@endif)</span>
                            @else
                                Gratis
                            @endif
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($canManage)
                <button wire:click="startEditingFees" class="mt-3 text-sm text-primary hover:underline">
                    Edit biaya &amp; perangkat
                </button>
            @endif
        @endif
    </div>

    {{-- Nomor Keluarga (v0.29.3) — nomor WhatsApp keluarga yang boleh memakai
         bot atas nama pelanggan ini (maks 3, unik global). Pesan dari nomor ini
         → menu pelanggan. --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-1">Nomor Keluarga</h2>
        <p class="text-xs text-gray-500 mb-3">Maks 3 nomor. Nomor ini dikenali bot WhatsApp sebagai milik pelanggan ini (selain nomor utama).</p>

        @if ($familyNumbers->isEmpty())
            <p class="text-sm text-gray-400 mb-3">Belum ada nomor keluarga.</p>
        @else
            <ul class="mb-3 space-y-1">
                @foreach ($familyNumbers as $fam)
                    <li class="flex items-center justify-between text-sm">
                        <span class="font-mono text-gray-800">{{ $fam->phone_number }}</span>
                        @if ($canManage)
                            <button type="button" wire:click="removeFamilyNumber({{ $fam->id }})"
                                wire:confirm="Hapus nomor keluarga {{ $fam->phone_number }}?"
                                class="text-red-600 hover:underline text-xs">Hapus</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($canManage && $familyNumbers->count() < 3)
            <div class="flex items-start gap-2">
                <div class="flex-1">
                    <input type="text" wire:model="newFamilyNumber" placeholder="08xxxxxxxxxx"
                        class="w-full border border-gray-300 rounded-md px-3 py-2 text-sm font-mono">
                    @error('newFamilyNumber') <p class="text-xs text-red-600 mt-1">{{ $message }}</p> @enderror
                </div>
                <button type="button" wire:click="addFamilyNumber"
                    class="px-3 py-2 bg-primary text-white text-sm rounded-md hover:opacity-90">Tambah</button>
            </div>
        @endif
    </div>

    {{-- Kredensial PPPoE (v0.12.2) — baca radcheck/radreply lewat
         App\Services\Network\RadiusCredentialService, sumber sama
         (RadiusUsernameResolver) yang dipakai kolom "Jatuh Tempo" di
         Daftar Pelanggan. --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Kredensial PPPoE</h2>

        @if ($radiusCredential === null)
            <span class="px-2 py-1 text-xs rounded-full bg-gray-100 text-gray-500">Belum di FreeRADIUS</span>
        @else
            <dl class="grid grid-cols-2 gap-2 text-sm items-center">
                <dt class="text-gray-500">Username</dt>
                <dd class="text-gray-800 font-mono">{{ $radiusCredential['username'] }}</dd>

                <dt class="text-gray-500">Password</dt>
                <dd x-data="{ showPw: false }">
                    <span class="font-mono text-gray-800" x-show="showPw">{{ $radiusCredential['password'] }}</span>
                    <span class="font-mono text-gray-800" x-show="!showPw" x-cloak>&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;</span>
                    <button type="button" @click="showPw = !showPw" class="ml-2 text-xs text-primary hover:underline" x-text="showPw ? 'Sembunyikan' : 'Lihat'"></button>
                </dd>

                <dt class="text-gray-500">Status</dt>
                <dd>
                    <span class="px-2 py-1 text-xs rounded-full {{ $radiusCredential['enabled'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500' }}">
                        {{ $radiusCredential['enabled'] ? 'Aktif' : 'Nonaktif' }}
                    </span>
                </dd>

                @if ($radiusCredential['framed_pool'])
                    <dt class="text-gray-500">Framed-Pool</dt>
                    <dd class="text-gray-800 font-mono">{{ $radiusCredential['framed_pool'] }}</dd>
                @endif
            </dl>
        @endif
    </div>

    {{-- Invoice khusus pelanggan ini (v0.9.12) --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Invoice</h2>

        @if ($customerInvoices->isEmpty())
            <p class="text-sm text-gray-500">
                Belum ada invoice. Invoice dibuat otomatis saat pelanggan diperpanjang (aksi
                &ldquo;Perpanjang&rdquo; di Daftar Pelanggan).
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs text-gray-500 uppercase border-b border-gray-200">
                            <th class="py-2 pr-3">No. Invoice</th>
                            <th class="py-2 pr-3">Deskripsi</th>
                            <th class="py-2 pr-3 text-right">Jumlah</th>
                            <th class="py-2 pr-3">Periode</th>
                            <th class="py-2 pr-3">Jatuh Tempo</th>
                            <th class="py-2 pr-3">Status</th>
                            <th class="py-2 pr-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($customerInvoices as $inv)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-3 font-mono text-xs text-gray-800">{{ $inv->invoice_number }}</td>
                                <td class="py-2 pr-3 text-gray-600">{{ $inv->lineItems->first()?->description ?? '—' }}</td>
                                <td class="py-2 pr-3 text-right text-gray-800">Rp {{ number_format((float) $inv->grand_total, 0, ',', '.') }}</td>
                                <td class="py-2 pr-3 text-gray-600 whitespace-nowrap">{{ $inv->period_start->translatedFormat('d M y') }} &ndash; {{ $inv->period_end->translatedFormat('d M y') }}</td>
                                <td class="py-2 pr-3 text-gray-600 whitespace-nowrap">{{ $inv->due_date->translatedFormat('d M y') }}</td>
                                <td class="py-2 pr-3">
                                    <span @class([
                                        'inline-block px-2 py-0.5 rounded-full text-xs font-medium',
                                        'bg-green-100 text-green-700' => $inv->status->value === 'paid',
                                        'bg-yellow-100 text-yellow-700' => in_array($inv->status->value, ['draft', 'pending'], true),
                                        'bg-red-100 text-red-700' => in_array($inv->status->value, ['overdue', 'cancelled'], true),
                                    ])>{{ $inv->status->label() }}</span>
                                </td>
                                <td class="py-2 pr-3 text-right">
                                    <span x-data="{ open: false }" class="relative inline-block">
                                        <button type="button" @click="open = !open" @click.outside="open = false" class="text-gray-600 hover:underline text-xs">
                                            Cetak &#9662;
                                        </button>
                                        <div x-show="open" x-cloak class="absolute right-0 z-10 mt-1 w-44 rounded-md border border-gray-200 bg-white py-1 text-left shadow-lg">
                                            <a href="{{ route('web.invoices.print', $inv) }}" target="_blank" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">Print Standar (A4)</a>
                                            <a href="{{ route('web.invoices.print', ['invoice' => $inv, 'format' => 'thermal', 'width' => '80']) }}" target="_blank" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">Print Thermal 80mm</a>
                                            <a href="{{ route('web.invoices.print', ['invoice' => $inv, 'format' => 'thermal', 'width' => '58']) }}" target="_blank" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">Print Thermal 58mm</a>
                                            {{-- v0.13.5.5.1 — Paid → hanya Kuitansi; selain Paid → hanya PDF
                                                 invoice. Route PDF Paid tak dihapus, cuma tak ditampilkan. --}}
                                            @if ($inv->status->value === 'paid')
                                                <a href="{{ route('web.invoices.receipt', $inv) }}" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 border-t border-gray-100">Unduh Kuitansi</a>
                                            @else
                                                <a href="{{ route('web.invoices.pdf', $inv) }}" class="block px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 border-t border-gray-100">Unduh PDF</a>
                                            @endif
                                            @if ($canManageInvoices)
                                                @if ($inv->status->value === 'paid')
                                                    <button type="button" wire:click="confirmSendReceipt({{ $inv->id }})" @click="open = false" class="block w-full text-left px-3 py-1.5 text-xs text-primary hover:bg-gray-50 border-t border-gray-100">Kirim Kuitansi via WhatsApp</button>
                                                @else
                                                    <button type="button" wire:click="confirmSendPdf({{ $inv->id }})" @click="open = false" class="block w-full text-left px-3 py-1.5 text-xs text-primary hover:bg-gray-50 border-t border-gray-100">Kirim PDF via WhatsApp</button>
                                                @endif
                                            @endif
                                        </div>
                                    </span>
                                    @php($marker = $invoiceSendMarkers[$inv->id] ?? null)
                                    @if ($marker !== null)
                                        @if ($marker['is_test'])
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs bg-amber-100 text-amber-700" title="Kiriman uji — pelanggan tidak menerima">Uji</span>
                                        @elseif ($marker['status'] === 'failed')
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs bg-red-100 text-red-700">Gagal</span>
                                        @else
                                            <span class="ml-1 inline-flex items-center px-1.5 py-0.5 rounded text-xs bg-green-100 text-green-700" title="{{ $marker['at']?->translatedFormat('d M Y H:i') }}">Terkirim</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-400">Menampilkan {{ $customerInvoices->count() }} invoice terbaru. Overview semua pelanggan: menu <span class="font-medium">Invoice</span> (Billing &amp; Finance).</p>
        @endif
    </div>

    {{-- Pesan Masuk WhatsApp (v0.13.6) — read-only, tertaut nomor pelanggan --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Pesan Masuk WhatsApp</h2>
        @if ($incomingWhatsappMessages->isEmpty())
            <p class="text-sm text-gray-400">Belum ada pesan masuk dari nomor pelanggan ini.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="text-gray-500 border-b border-gray-200">
                        <tr>
                            <th class="py-2 pr-4">Waktu</th>
                            <th class="py-2 pr-4">Pesan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($incomingWhatsappMessages as $msg)
                            <tr class="border-b border-gray-100">
                                <td class="py-2 pr-4 whitespace-nowrap align-top">{{ $msg->received_at->format('d/m/Y H:i') }}</td>
                                <td class="py-2 pr-4 max-w-md">
                                    @include('livewire.whatsapp.partials.incoming-media-cell', ['msg' => $msg])
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-400">Menampilkan {{ $incomingWhatsappMessages->count() }} pesan masuk terbaru (read-only).</p>
        @endif
    </div>

    {{-- Status lifecycle --}}
    @if ($canManage)
        <div class="p-4 border border-gray-200 rounded-md">
            <h2 class="text-sm font-semibold text-gray-700 mb-2">Ubah Status</h2>

            @if ($availableTransitions->isEmpty())
                <p class="text-sm text-gray-500">Status ini bersifat final, tidak ada transisi yang tersedia.</p>
            @else
                <form wire:submit="updateStatus" class="flex gap-2">
                    <select wire:model="selectedStatus" class="rounded-md border-gray-300 shadow-sm">
                        <option value="">Pilih status tujuan...</option>
                        @foreach ($availableTransitions as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-4 py-2 bg-primary text-white rounded-md hover:opacity-90">Ubah</button>
                </form>
                @error('selectedStatus') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
            @endif
        </div>
    @endif

    {{-- Device CPE --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Device CPE</h2>

        @if (session('device_bound_message'))
            <p class="text-sm text-green-700 bg-green-50 border border-green-200 rounded-md px-3 py-2 mb-3">
                {{ session('device_bound_message') }}
            </p>
        @endif

        @if ($cpeDevice)
            <dl class="grid grid-cols-2 gap-2 text-sm mb-2">
                <dt class="text-gray-500">Serial Number</dt>
                <dd class="text-gray-800 font-mono">{{ $cpeDevice->serial_number }}</dd>
                <dt class="text-gray-500">Status</dt>
                <dd class="text-gray-800">{{ $cpeDevice->status->label() }}</dd>
            </dl>
            <p class="text-xs text-gray-500">
                Sudah ter-bind ke device ini. Mau ganti perangkat? Buka
                <a href="{{ route('web.cpe-devices.show', $cpeDevice) }}" class="text-primary hover:underline">halaman detail device ini</a>
                dan pakai aksi "Ganti Modem" di sana — bukan form di halaman ini, supaya tidak ada dua jalur yang bisa saling tabrakan untuk customer yang sudah punya device.
            </p>
        @else
            <p class="text-sm text-gray-500 mb-3">Customer ini belum punya device CPE ter-bind.</p>

            @if ($canAddDevice)
                @if ($showAddDeviceForm)
                    <form wire:submit="bindDevice" class="p-3 bg-gray-50 rounded-md space-y-2">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Serial Number</label>
                            <input type="text" wire:model="newDeviceSerial" placeholder="mis. ZTEGCB399CEB" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm font-mono text-sm">
                            @error('newDeviceSerial') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                        </div>
                        <div class="flex gap-2">
                            <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Bind Device</button>
                            <button type="button" wire:click="cancelAddDeviceForm" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">Batal</button>
                        </div>
                    </form>
                @else
                    <button wire:click="openAddDeviceForm" class="text-sm text-primary hover:underline">+ Tambah Device CPE</button>
                @endif
            @endif
        @endif
    </div>

    {{-- Kontak keluarga --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-semibold text-gray-700">Kontak Keluarga</h2>
            @if ($canManage)
                <button wire:click="openContactForm" class="text-sm text-primary hover:underline">+ Tambah kontak</button>
            @endif
        </div>

        @if ($showContactForm)
            <form wire:submit="saveContact" class="mb-4 p-3 bg-gray-50 rounded-md space-y-2">
                <div>
                    <label class="block text-sm font-medium text-gray-700">Nama</label>
                    <input type="text" wire:model="contactName" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('contactName') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Telepon</label>
                    <input type="text" wire:model="contactPhone" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    @error('contactPhone') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Hubungan Keluarga</label>
                    <input type="text" wire:model="contactRelationship" placeholder="Istri, Anak, dst." class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700">Access Level</label>
                    <select wire:model="contactAccessLevel" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">Pilih...</option>
                        @foreach ($accessLevels as $level)
                            <option value="{{ $level->value }}">{{ $level->label() }}</option>
                        @endforeach
                    </select>
                    @error('contactAccessLevel') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                </div>
                <div class="space-y-1">
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="contactCanViewBilling"> Bisa lihat billing
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="contactCanRequestServiceChange"> Bisa request perubahan layanan
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="contactCanReceiveNotifications"> Terima notifikasi
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" wire:model="contactIsAuthorized"> Jadikan authorized contact
                    </label>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">Simpan</button>
                    <button type="button" wire:click="cancelContactForm" class="px-4 py-2 bg-gray-200 rounded-md hover:bg-gray-300">Batal</button>
                </div>
            </form>
        @endif

        <ul class="divide-y divide-gray-200">
            @forelse ($contacts as $contact)
                <li wire:key="contact-{{ $contact->id }}" class="py-2 flex items-center justify-between text-sm">
                    <div>
                        <span class="font-medium">{{ $contact->name }}</span>
                        <span class="text-gray-500">({{ $contact->relationship ?? '-' }}) &middot; {{ $contact->phone_number }}</span>
                        <span class="px-2 py-0.5 text-xs rounded-full bg-gray-100">{{ $contact->access_level->label() }}</span>
                        @if ($contact->is_authorized_contact)
                            <span class="px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-800">Authorized Contact</span>
                        @endif
                    </div>
                    @if ($canManage)
                        <div class="flex gap-3">
                            <button wire:click="openContactForm({{ $contact->id }})" class="text-primary hover:underline">Edit</button>
                            <button wire:click="deleteContact({{ $contact->id }})" wire:confirm="Hapus kontak ini?" class="text-red-600 hover:underline">Hapus</button>
                        </div>
                    @endif
                </li>
            @empty
                <li class="py-3 text-center text-gray-500 text-sm">Belum ada kontak keluarga.</li>
            @endforelse
        </ul>
    </div>

    {{-- Timeline --}}
    <div class="p-4 border border-gray-200 rounded-md">
        <h2 class="text-sm font-semibold text-gray-700 mb-3">Timeline</h2>
        <ul class="space-y-3">
            @forelse ($timelineEntries as $entry)
                <li wire:key="timeline-{{ $entry->id }}" class="text-sm border-l-2 border-gray-200 pl-3">
                    <p class="text-gray-800">{{ $entry->description }}</p>
                    <p class="text-xs text-gray-500">
                        {{ $entry->created_at->format('d M Y H:i') }}
                        @if ($entry->actor) &middot; oleh {{ $entry->actor->name }} @endif
                    </p>
                </li>
            @empty
                <li class="text-sm text-gray-500">Belum ada aktivitas.</li>
            @endforelse
        </ul>
        <div class="mt-3">
            {{ $timelineEntries->links() }}
        </div>
    </div>

    @include('billing.partials.send-invoice-pdf-modal')
    @include('billing.partials.send-receipt-modal')

    {{-- Modal opt-out / opt-in notifikasi otomatis (v0.28.1 T1) --}}
    @if ($showOptOutModal)
        <div class="fixed inset-0 z-[1100] flex items-center justify-center bg-black/40 p-4" wire:click.self="cancelOptOut">
            <div class="w-full max-w-md rounded-lg bg-white shadow-xl">
                <div class="border-b border-gray-200 px-5 py-3">
                    <h3 class="text-base font-semibold text-gray-800">
                        {{ $customer->auto_notify_opt_out ? 'Aktifkan Notifikasi Otomatis (Opt-in)' : 'Berhentikan Notifikasi Otomatis (Opt-out)' }}
                    </h3>
                </div>

                <div class="px-5 py-4 space-y-3 text-sm">
                    <p class="text-gray-600">
                        @if ($customer->auto_notify_opt_out)
                            Pelanggan <span class="font-semibold">{{ $customer->name }}</span> akan MENERIMA lagi notifikasi WhatsApp otomatis.
                        @else
                            Pelanggan <span class="font-semibold">{{ $customer->name }}</span> TIDAK akan menerima notifikasi WhatsApp otomatis.
                            Kirim manual oleh admin tetap bisa.
                        @endif
                    </p>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Alasan <span class="text-red-600">*</span></label>
                        <textarea wire:model="optOutReason" rows="2"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                            placeholder="mis. permintaan pelanggan lewat telepon"></textarea>
                        @error('optOutReason') <span class="text-sm text-red-600">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-gray-200 px-5 py-3">
                    <button type="button" wire:click="cancelOptOut" class="px-3 py-1.5 text-sm text-gray-600 hover:underline">Batal</button>
                    <button type="button" wire:click="submitOptOut" wire:loading.attr="disabled"
                        class="px-4 py-1.5 text-sm text-white rounded-md hover:opacity-90 {{ $customer->auto_notify_opt_out ? 'bg-green-600' : 'bg-red-600' }}">
                        {{ $customer->auto_notify_opt_out ? 'Aktifkan (Opt-in)' : 'Opt-out' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
