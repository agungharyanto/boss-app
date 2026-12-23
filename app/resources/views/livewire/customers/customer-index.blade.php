<div class="p-4 md:p-6 max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-semibold text-gray-800">{{ __('Data Pelanggan') }}</h1>

        @unless ($referrerView)
            <div class="flex gap-2">
                @if ($canExport)
                    <button type="button" wire:click="export" wire:loading.attr="disabled"
                        class="inline-flex items-center gap-1 px-4 min-h-[44px] bg-white border border-gray-300 text-gray-700 rounded-md hover:bg-gray-50 disabled:opacity-50">
                        <span aria-hidden="true">⬇</span> {{ __('Export CSV') }}
                    </button>
                @endif
                @if ($canRegister)
                    <a href="{{ route('web.customers.register') }}" class="inline-flex items-center px-4 min-h-[44px] bg-green-600 text-white rounded-md hover:bg-green-700">
                        {{ __('Registrasi Pelanggan') }}
                    </a>
                @endif
            </div>
        @endunless
    </div>

    @if ($referrerView)
        <p class="mb-4 text-sm text-gray-500">
            {{ __('Anda masuk sebagai Referral. Gunakan tombol Perpanjang untuk mencatat perpanjangan langganan pelanggan.') }}
        </p>
    @endif

    @if ($renewFlash)
        <p class="mb-4 text-sm text-green-700 bg-green-50 border border-green-200 rounded-md px-3 py-2">{{ $renewFlash }}</p>
    @endif
    @if ($renewError)
        <p class="mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded-md px-3 py-2">{{ $renewError }}</p>
    @endif

    <div class="flex flex-col md:flex-row md:flex-wrap gap-3 mb-4">
        <input
            type="text" wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Cari nama, CID, atau nomor telepon...') }}"
            class="w-full md:flex-1 rounded-md border-gray-300 shadow-sm text-base md:text-sm min-h-[44px] md:min-h-0"
        >
        <select wire:model.live="statusFilter" class="w-full md:w-auto rounded-md border-gray-300 shadow-sm text-base md:text-sm min-h-[44px] md:min-h-0">
            <option value="">{{ __('Semua Status') }}</option>
            @foreach (\App\Enums\CustomerStatus::cases() as $status)
                <option value="{{ $status->value }}">{{ $status->label() }}</option>
            @endforeach
        </select>
        @unless ($referrerView)
            {{-- v0.30.1 — filter Owner Data: Semua / Langsung / tiap reseller tenant --}}
            <select wire:model.live="ownerFilter" class="w-full md:w-auto rounded-md border-gray-300 shadow-sm text-base md:text-sm min-h-[44px] md:min-h-0">
                <option value="">{{ __('Semua Owner Data') }}</option>
                <option value="direct">{{ __('Langsung') }}</option>
                @foreach ($resellerOptions as $reseller)
                    <option value="{{ $reseller->id }}">{{ $reseller->name }}</option>
                @endforeach
            </select>
            {{-- v0.10.6 — filter Wilayah Layanan + "perlu dicek" --}}
            <select wire:model.live="regionFilter" class="w-full md:w-auto rounded-md border-gray-300 shadow-sm text-base md:text-sm min-h-[44px] md:min-h-0">
                <option value="">{{ __('Semua Wilayah') }}</option>
                @foreach ($serviceRegions as $region)
                    <option value="{{ $region->id }}">{{ $region->name }}</option>
                @endforeach
            </select>
            <label class="inline-flex items-center gap-2 text-sm text-gray-700 min-h-[44px] md:min-h-0">
                <input type="checkbox" wire:model.live="needsReviewFilter" class="rounded border-gray-300 w-5 h-5">
                {{ __('Alamat perlu dicek') }}
            </label>

            {{-- v0.30.1 — "Urutkan" khusus HP (tabel sortable hanya tampil md+) --}}
            <div class="flex gap-2 md:hidden">
                <select wire:model.live="sortColumn" class="flex-1 rounded-md border-gray-300 shadow-sm text-base min-h-[44px]">
                    <option value="">{{ __('Urutkan: Default') }}</option>
                    <option value="cid">{{ __('CID') }}</option>
                    <option value="name">{{ __('Nama') }}</option>
                    <option value="package">{{ __('Paket') }}</option>
                    <option value="owner">{{ __('Owner Data') }}</option>
                    <option value="status">{{ __('Status') }}</option>
                    <option value="renewed">{{ __('Diperpanjang') }}</option>
                    <option value="due">{{ __('Jatuh Tempo') }}</option>
                </select>
                @if ($sortColumn !== '')
                    <button type="button" wire:click="toggleSortDir"
                        class="px-4 min-h-[44px] rounded-md border border-gray-300 text-gray-700 hover:bg-gray-50"
                        aria-label="{{ __('Balik arah urutan') }}">
                        {{ $sortDir === 'asc' ? '▲' : '▼' }}
                    </button>
                @endif
            </div>
        @endunless
    </div>

    @php
        // v0.30.1 — helper header sortable: kembalikan [aria-sort, panah].
        $sortMeta = function (string $col) use ($sortColumn, $sortDir) {
            $active = $sortColumn === $col;

            return [
                $active ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none',
                $active ? ($sortDir === 'asc' ? '▲' : '▼') : '',
            ];
        };
        $dueBadge = fn ($status) => match ($status) {
            'paid' => 'bg-green-100 text-green-700',
            'overdue' => 'bg-red-100 text-red-700',
            default => 'bg-gray-100 text-gray-500',
        };
    @endphp

    {{-- ============ TABEL (md ke atas) ============ --}}
    <div class="hidden md:block overflow-x-auto border border-gray-200 rounded-md">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    @foreach ([['cid', 'CID'], ['name', 'Nama']] as [$col, $label])
                        @php [$as, $ar] = $sortMeta($col); @endphp
                        <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                            <button type="button" wire:click="sortBy('{{ $col }}')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                {{ __($label) }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                            </button>
                        </th>
                    @endforeach
                    <th scope="col" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Telepon') }}</th>
                    @unless ($referrerView)
                        @php [$as, $ar] = $sortMeta('package'); @endphp
                        <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                            <button type="button" wire:click="sortBy('package')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                {{ __('Paket') }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                            </button>
                        </th>
                        @php [$as, $ar] = $sortMeta('owner'); @endphp
                        <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                            <button type="button" wire:click="sortBy('owner')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                {{ __('Owner Data') }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                            </button>
                        </th>
                    @endunless
                    @php [$as, $ar] = $sortMeta('status'); @endphp
                    <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                        <button type="button" wire:click="sortBy('status')" class="inline-flex items-center gap-1 hover:text-gray-700">
                            {{ __('Status') }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                        </button>
                    </th>
                    @unless ($referrerView)
                        <th scope="col" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">{{ __('Koneksi') }}</th>
                        @php [$as, $ar] = $sortMeta('renewed'); @endphp
                        <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                            <button type="button" wire:click="sortBy('renewed')" class="inline-flex items-center gap-1 hover:text-gray-700">
                                {{ __('Diperpanjang') }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                            </button>
                        </th>
                    @endunless
                    @php [$as, $ar] = $sortMeta('due'); @endphp
                    <th scope="col" aria-sort="{{ $as }}" class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">
                        <button type="button" wire:click="sortBy('due')" class="inline-flex items-center gap-1 hover:text-gray-700">
                            {{ __('Jatuh Tempo') }} <span aria-hidden="true" class="text-gray-400">{{ $ar }}</span>
                        </button>
                    </th>
                    <th scope="col" class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($customers as $customer)
                    @php
                        $latestInvoice = $latestInvoiceByCustomer[$customer->id] ?? null;
                        $paidInvoice = $latestPaidByCustomer[$customer->id] ?? null;
                        $ls = $linkStateByCustomer[$customer->id] ?? null;
                    @endphp
                    <tr wire:key="customer-row-{{ $customer->id }}">
                        <td class="px-4 py-2 font-mono text-sm">{{ $customer->cid ?? '—' }}</td>
                        <td class="px-4 py-2">{{ $customer->name }}</td>
                        <td class="px-4 py-2">{{ $customer->phone_number }}</td>
                        @unless ($referrerView)
                            <td class="px-4 py-2 text-sm text-gray-700">{{ $customer->pppPackage?->name ?? '—' }}</td>
                            <td class="px-4 py-2 text-sm text-gray-700">{{ $customer->reseller?->name ?? __('Langsung') }}</td>
                        @endunless
                        <td class="px-4 py-2">
                            <span class="px-2 py-1 text-xs rounded-full bg-gray-100">{{ $customer->status->label() }}</span>
                        </td>
                        @unless ($referrerView)
                            <td class="px-4 py-2">
                                @if ($ls)
                                    <span class="px-2 py-1 text-xs rounded-full {{ $ls->status->badgeClasses() }}">{{ $ls->status->label() }}</span>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap text-sm text-gray-600">
                                {{ $paidInvoice && $paidInvoice->paid_at ? $paidInvoice->paid_at->timezone('Asia/Jakarta')->toDateString() : '—' }}
                            </td>
                        @endunless
                        <td class="px-4 py-2 whitespace-nowrap">
                            @if ($latestInvoice)
                                <span class="text-sm text-gray-600">{{ $latestInvoice->due_date->toDateString() }}</span>
                                <span class="ml-1 px-2 py-0.5 rounded-full text-xs {{ $dueBadge($latestInvoice->status->value) }}">{{ $latestInvoice->status->label() }}</span>
                            @else
                                <span class="text-sm text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right whitespace-nowrap">
                            <button type="button" wire:click="openRenew({{ $customer->id }})"
                                title="{{ __('Perpanjang Langganan') }}"
                                class="inline-flex items-center gap-1 text-amber-600 hover:underline">
                                <span aria-hidden="true">⚡</span> {{ __('Perpanjang') }}
                            </button>
                            @unless ($referrerView)
                                <a href="{{ route('web.customers.show', $customer) }}" class="ml-3 text-primary hover:underline">
                                    {{ __('Detail') }}
                                </a>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $referrerView ? 6 : 10 }}" class="px-4 py-6 text-center text-gray-500">{{ __('Belum ada data pelanggan.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ============ KARTU (di bawah md) ============ --}}
    <div class="md:hidden space-y-3">
        @forelse ($customers as $customer)
            @php
                $latestInvoice = $latestInvoiceByCustomer[$customer->id] ?? null;
                $paidInvoice = $latestPaidByCustomer[$customer->id] ?? null;
                $ls = $linkStateByCustomer[$customer->id] ?? null;
            @endphp
            <div wire:key="customer-card-{{ $customer->id }}" class="border border-gray-200 rounded-md p-4 bg-white">
                <div class="flex items-start justify-between gap-2">
                    <span class="font-medium text-gray-800">{{ $customer->name }}</span>
                    <span class="px-2 py-1 text-xs rounded-full bg-gray-100 shrink-0">{{ $customer->status->label() }}</span>
                </div>
                <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
                    <div><dt class="text-gray-500 text-xs">{{ __('CID') }}</dt><dd class="font-mono">{{ $customer->cid ?? '—' }}</dd></div>
                    <div><dt class="text-gray-500 text-xs">{{ __('Telepon') }}</dt><dd>{{ $customer->phone_number }}</dd></div>
                    @unless ($referrerView)
                        <div><dt class="text-gray-500 text-xs">{{ __('Paket') }}</dt><dd>{{ $customer->pppPackage?->name ?? '—' }}</dd></div>
                        <div>
                            <dt class="text-gray-500 text-xs">{{ __('Koneksi') }}</dt>
                            <dd>
                                @if ($ls)
                                    <span class="px-2 py-0.5 text-xs rounded-full {{ $ls->status->badgeClasses() }}">{{ $ls->status->label() }}</span>
                                @else — @endif
                            </dd>
                        </div>
                        <div><dt class="text-gray-500 text-xs">{{ __('Diperpanjang') }}</dt><dd>{{ $paidInvoice && $paidInvoice->paid_at ? $paidInvoice->paid_at->timezone('Asia/Jakarta')->toDateString() : '—' }}</dd></div>
                    @endunless
                    <div>
                        <dt class="text-gray-500 text-xs">{{ __('Jatuh Tempo') }}</dt>
                        <dd>
                            @if ($latestInvoice)
                                {{ $latestInvoice->due_date->toDateString() }}
                                <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] {{ $dueBadge($latestInvoice->status->value) }}">{{ $latestInvoice->status->label() }}</span>
                            @else — @endif
                        </dd>
                    </div>
                    @unless ($referrerView)
                        <div><dt class="text-gray-500 text-xs">{{ __('Owner Data') }}</dt><dd>{{ $customer->reseller?->name ?? __('Langsung') }}</dd></div>
                    @endunless
                </dl>
                <div class="mt-3 flex items-center gap-3">
                    <button type="button" wire:click="openRenew({{ $customer->id }})"
                        class="inline-flex items-center justify-center gap-1 min-h-[44px] px-4 text-amber-700 bg-amber-50 border border-amber-200 rounded-md flex-1">
                        <span aria-hidden="true">⚡</span> {{ __('Perpanjang') }}
                    </button>
                    @unless ($referrerView)
                        <a href="{{ route('web.customers.show', $customer) }}"
                            class="inline-flex items-center justify-center min-h-[44px] px-4 text-primary border border-gray-200 rounded-md flex-1">
                            {{ __('Detail') }}
                        </a>
                    @endunless
                </div>
            </div>
        @empty
            <div class="border border-gray-200 rounded-md p-6 text-center text-gray-500">{{ __('Belum ada data pelanggan.') }}</div>
        @endforelse
    </div>

    <div class="mt-4">
        {{ $customers->links() }}
    </div>

    {{-- ---------- Modal Perpanjang Langganan ---------- --}}
    @if ($renewModalOpen && $renewCustomer)
        <x-modal wire:click.self="closeRenew" max-width="max-w-md" panel-class="rounded-lg shadow-xl p-5 space-y-4">
                <h3 class="text-base font-semibold text-gray-800">{{ __('Perpanjang Langganan') }}</h3>

                <div class="text-sm text-gray-700 space-y-1 bg-gray-50 border border-gray-200 rounded-md p-3">
                    <p><span class="text-gray-500">{{ __('Pelanggan') }}:</span> <span class="font-medium">{{ $renewCustomer->name }}</span></p>
                    <p><span class="text-gray-500">{{ __('CID') }}:</span> <span class="font-mono">{{ $renewCustomer->cid ?? '—' }}</span></p>
                    <p><span class="text-gray-500">{{ __('Paket saat ini') }}:</span> {{ $renewCustomer->pppPackage?->name ?? '—' }}</p>
                </div>

                @if ($renewError && ! $renewAlreadyPaidThisMonth)
                    <p class="text-sm text-red-700 bg-red-50 border border-red-200 rounded-md px-3 py-2">{{ $renewError }}</p>
                @endif

                @if ($renewAlreadyPaidThisMonth)
                    <div class="text-sm text-red-700 bg-red-50 border border-red-200 rounded-md px-3 py-2">
                        <p class="font-medium">{{ __('Periode ini sudah dibayar.') }}</p>
                        <p class="mt-1">{{ __('Pelanggan ini sudah tercatat bayar untuk periode bulan ini. Hubungi admin kalau ada kebutuhan koreksi.') }}</p>
                    </div>

                    <div class="flex justify-end pt-1">
                        <button type="button" wire:click="closeRenew"
                            class="px-3 py-2 text-sm text-gray-600 hover:underline">{{ __('Tutup') }}</button>
                    </div>
                @else

                <div>
                    <label class="block text-sm font-medium text-gray-700">{{ __('Ubah Paket (Opsional)') }}</label>
                    <select wire:model="renewNewPackageId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm">
                        <option value="">{{ __('— Tidak ganti paket —') }}</option>
                        @foreach ($packages as $pkg)
                            <option value="{{ $pkg->id }}" @disabled($pkg->id === $renewCustomer->ppp_package_id)>
                                {{ $pkg->name }}{{ $pkg->id === $renewCustomer->ppp_package_id ? ' ('.__('paket saat ini').')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-500 mt-1">{{ __('Kosongkan kalau paket tidak berubah. Hanya mengubah data BOSS App — tidak menyentuh router/RADIUS.') }}</p>
                </div>

                {{-- Multi-bulan — ADMIN ONLY. Tidak dirender sama sekali untuk
                     Referrer self-service (selalu implisit 1 bulan, periode
                     berjalan). --}}
                @unless ($referrerView)
                    <div class="border-t border-gray-100 pt-3 space-y-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Jumlah Bulan') }}</label>
                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                @foreach ([1, 3, 6, 12] as $preset)
                                    <button type="button" wire:click="$set('renewMonths', {{ $preset }})"
                                        class="px-3 py-1 text-sm rounded-md border {{ $renewMonths === $preset ? 'bg-primary text-white border-primary' : 'border-gray-300 hover:bg-gray-50' }}">
                                        {{ $preset }}
                                    </button>
                                @endforeach
                                <input type="number" min="1" max="60" wire:model.live="renewMonths"
                                    class="w-20 rounded-md border-gray-300 shadow-sm text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">{{ __('Mulai dari Periode') }}</label>
                            <input type="month" wire:model="renewStartPeriod"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm text-sm">
                            <p class="text-xs text-gray-500 mt-1">{{ __('Default: periode belum-terbayar paling awal. Semua periode dalam rentang dicek — kalau ada yang sudah dibayar, transaksi ditolak.') }}</p>
                        </div>
                        @if ($renewMonths > 1)
                            <p class="text-xs text-amber-700">{{ __('Untuk :n bulan, Referrer eligible mendapat komisi Titip :n×.', ['n' => $renewMonths]) }}</p>
                        @endif
                    </div>
                @endunless

                @if ($actingReferrer)
                    {{-- OTP wajib untuk acting Referrer --}}
                    <div class="border-t border-gray-100 pt-3 space-y-3">
                        @if (! $renewOtpSent)
                            <p class="text-xs text-gray-500">
                                {{ __('Kode verifikasi 6 digit akan dikirim ke WhatsApp Anda') }} ({{ $actingReferrer->phone }}).
                            </p>
                            <button type="button" wire:click="sendRenewOtp" wire:loading.attr="disabled"
                                class="px-3 py-2 text-sm bg-primary text-white rounded-md hover:opacity-90 disabled:opacity-50">
                                {{ __('Kirim Kode Verifikasi') }}
                            </button>
                        @else
                            <p class="text-xs text-gray-500">{{ __('Kode 6 digit dikirim ke WhatsApp Anda. Berlaku 5 menit.') }}</p>
                            @if ($renewOtpResent)
                                <p class="text-xs text-green-600">{{ __('Kode baru telah dikirim ulang.') }}</p>
                            @endif
                            <div class="flex items-center gap-2">
                                <input type="text" inputmode="numeric" maxlength="6" wire:model="renewOtp"
                                    placeholder="______" @disabled($renewOtpVerified)
                                    class="w-32 text-center tracking-[0.4em] rounded-md border-gray-300 shadow-sm disabled:bg-gray-100">
                                @if ($renewOtpVerified)
                                    <span class="text-sm text-green-700">✓ {{ __('Terverifikasi') }}</span>
                                @else
                                    <button type="button" wire:click="verifyRenewOtp" wire:loading.attr="disabled"
                                        class="px-3 py-2 text-sm border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-50">
                                        {{ __('Verifikasi') }}
                                    </button>
                                    <button type="button" wire:click="resendRenewOtp" wire:loading.attr="disabled"
                                        class="text-xs text-primary hover:underline disabled:opacity-50">{{ __('Kirim ulang') }}</button>
                                @endif
                            </div>
                        @endif
                        @error('renewOtp') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                @else
                    <div class="border-t border-gray-100 pt-3">
                        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-md px-3 py-2">
                            {{ __('Akun Anda tidak tertaut ke Referral — verifikasi OTP tidak berlaku. Perpanjangan dicatat atas otoritas admin Anda, tanpa komisi.') }}
                        </p>
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" wire:click="closeRenew"
                        class="px-3 py-2 text-sm text-gray-600 hover:underline">{{ __('Batal') }}</button>
                    <button type="button" wire:click="submitRenew" wire:loading.attr="disabled"
                        @disabled($actingReferrer && ! $renewOtpVerified)
                        class="px-4 py-2 text-sm bg-primary text-white rounded-md hover:opacity-90 disabled:opacity-50 disabled:cursor-not-allowed">
                        {{ __('Perpanjang') }}
                    </button>
                </div>
                @endif
        </x-modal>
    @endif
</div>
