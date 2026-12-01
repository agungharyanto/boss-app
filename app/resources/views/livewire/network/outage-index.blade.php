@php use App\Enums\LinkStatus; use App\Enums\OutageEventKind; @endphp
<div class="p-4 sm:p-6 max-w-6xl mx-auto" @if(in_array($tab, ['active','history'])) wire:poll.30s @endif>
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-semibold text-[color:var(--color-text,#111827)]">Gangguan</h1>
    </div>

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2 mb-4 border-b border-gray-200">
        @foreach ([
            'active' => 'Aktif',
            'history' => 'Riwayat',
            'pppoe' => 'PPPoE Bermasalah',
            'coverage' => 'Cakupan',
        ] as $key => $label)
            <button type="button" wire:click="selectTab('{{ $key }}')" wire:key="tab-{{ $key }}"
                class="px-3 py-2 text-sm font-medium border-b-2 -mb-px {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if (session('outage-note-saved'))
        <div class="mb-3 rounded-md bg-green-50 text-green-800 px-3 py-2 text-sm">{{ session('outage-note-saved') }}</div>
    @endif

    {{-- Detail insiden --}}
    @if ($selectedIncident)
        <div class="mb-6 rounded-lg border border-gray-200 bg-white p-4">
            <div class="flex items-start justify-between">
                <div>
                    <div class="text-lg font-semibold">{{ $selectedIncident->code }}
                        <span class="ml-2 text-xs px-2 py-0.5 rounded {{ $selectedIncident->status->value === 'open' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">{{ $selectedIncident->status->label() }}</span>
                        @unless ($selectedIncident->verified)
                            <span class="ml-1 text-xs px-2 py-0.5 rounded bg-orange-100 text-orange-800">belum terverifikasi</span>
                        @endunless
                    </div>
                    <div class="text-sm text-gray-600">{{ $selectedIncident->scope_type->label() }}: {{ $selectedIncident->scope_label }}</div>
                    <div class="text-xs text-gray-500 mt-1">Sejak {{ $selectedIncident->opened_at?->translatedFormat('d M Y H:i') }} · {{ $selectedIncident->affected_count }} terdampak</div>
                </div>
                <button type="button" wire:click="closeDetail" class="text-sm text-gray-500 hover:underline">Tutup</button>
            </div>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div>
                    <h3 class="text-sm font-semibold mb-2">Pelanggan Terdampak</h3>
                    <div class="space-y-1 max-h-72 overflow-auto">
                        @forelse ($selectedIncident->customers as $m)
                            <div class="text-sm flex items-center justify-between border-b border-gray-100 py-1">
                                <span>{{ $m->customer?->name ?? 'Subscription #'.$m->subscription_id }}</span>
                                <span class="text-xs {{ $m->recovered_at ? 'text-green-600' : 'text-red-600' }}">
                                    {{ $m->recovered_at ? 'pulih' : 'down' }}
                                </span>
                            </div>
                        @empty
                            <div class="text-sm text-gray-500">Tidak ada.</div>
                        @endforelse
                    </div>
                </div>
                <div>
                    <h3 class="text-sm font-semibold mb-2">Timeline</h3>
                    <div class="space-y-2 max-h-72 overflow-auto">
                        @foreach ($selectedIncident->events as $ev)
                            <div class="text-sm" wire:key="ev-{{ $ev->id }}">
                                <span class="text-xs text-gray-400">{{ $ev->occurred_at?->translatedFormat('d M H:i') }}</span>
                                <span class="text-xs font-medium text-gray-500">[{{ OutageEventKind::tryFrom($ev->kind)?->label() ?? $ev->kind }}]</span>
                                <div class="text-gray-800">{{ $ev->body }}@if($ev->actor) <span class="text-xs text-gray-400">— {{ $ev->actor->name }}</span>@endif</div>
                            </div>
                        @endforeach
                    </div>
                    @can('outage.manage')
                        <form wire:submit="addNote" class="mt-3">
                            <textarea wire:model="note" rows="2" class="w-full border-gray-300 rounded-md text-sm" placeholder="Tambah catatan..."></textarea>
                            @error('note') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                            <button type="submit" class="mt-1 px-3 py-1.5 text-sm bg-primary text-white rounded-md">Tambah Catatan</button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    @endif

    {{-- Tab: Aktif / Riwayat --}}
    @if (in_array($tab, ['active','history']))
        @php $list = $tab === 'active' ? $activeIncidents : $historyIncidents; @endphp
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr>
                        <th class="px-3 py-2">Kode</th>
                        <th class="px-3 py-2">Cakupan</th>
                        <th class="px-3 py-2">Terdampak</th>
                        <th class="px-3 py-2">Sejak</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($list as $inc)
                        <tr class="border-t border-gray-100" wire:key="inc-{{ $inc->id }}">
                            <td class="px-3 py-2 font-medium">{{ $inc->code }}</td>
                            <td class="px-3 py-2">{{ $inc->scope_type->label() }}: {{ $inc->scope_label }}
                                @unless ($inc->verified)<span class="ml-1 text-xs px-1.5 py-0.5 rounded bg-orange-100 text-orange-800">belum terverifikasi</span>@endunless
                            </td>
                            <td class="px-3 py-2">{{ $tab === 'active' ? ($inc->active_count ?? $inc->affected_count) : $inc->affected_count }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ ($tab==='active' ? $inc->opened_at : $inc->resolved_at)?->translatedFormat('d M H:i') }}</td>
                            <td class="px-3 py-2"><span class="text-xs px-2 py-0.5 rounded {{ $inc->status->value === 'open' ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800' }}">{{ $inc->status->label() }}</span></td>
                            <td class="px-3 py-2"><button type="button" wire:click="openIncident({{ $inc->id }})" class="text-primary hover:underline text-sm">Detail</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-3 py-6 text-center text-gray-500">Tidak ada insiden.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- Tab: PPPoE Bermasalah --}}
    @if ($tab === 'pppoe')
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr>
                        <th class="px-3 py-2">Pelanggan</th>
                        <th class="px-3 py-2">Sejak</th>
                        <th class="px-3 py-2">Terminate Cause</th>
                        <th class="px-3 py-2">VLAN 9 Terakhir Dicek</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pppoeIssues as $ls)
                        <tr class="border-t border-gray-100" wire:key="pi-{{ $ls->id }}">
                            <td class="px-3 py-2">{{ $ls->customer?->name ?? 'Subscription #'.$ls->subscription_id }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ $ls->status_since?->translatedFormat('d M H:i') }}</td>
                            <td class="px-3 py-2">{{ $ls->last_terminate_cause ?? '-' }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ $ls->vlan9_checked_at?->translatedFormat('d M H:i') ?? 'belum' }} ({{ $ls->vlan9_state?->label() ?? '-' }})</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-3 py-6 text-center text-gray-500">Tidak ada pelanggan PPPoE bermasalah.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    {{-- Tab: Cakupan --}}
    @if ($tab === 'coverage')
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (LinkStatus::cases() as $st)
                <div class="rounded-lg border border-gray-200 bg-white p-4">
                    <div class="text-xs text-gray-500">{{ $st->label() }}</div>
                    <div class="text-2xl font-semibold">{{ $coverage['by_status'][$st->value] ?? 0 }}</div>
                </div>
            @endforeach
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Total subscription dipantau</div>
                <div class="text-2xl font-semibold">{{ $coverage['total'] ?? 0 }}</div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">MAC VLAN 9 terpelajari</div>
                <div class="text-2xl font-semibold">{{ $coverage['with_mgmt_mac'] ?? 0 }}</div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Dengan port ODP terikat</div>
                <div class="text-2xl font-semibold">{{ $coverage['with_odp_port'] ?? 0 }}</div>
            </div>
        </div>
        <div class="mt-4 rounded-lg border border-gray-200 bg-white p-4">
            <h3 class="text-sm font-semibold mb-2">Tidak Terpantau ({{ ($coverage['unmonitored'] ?? collect())->count() }})</h3>
            <div class="flex flex-wrap gap-2 text-sm text-gray-700">
                @forelse ($coverage['unmonitored'] ?? [] as $ls)
                    <span class="px-2 py-1 bg-gray-100 rounded" wire:key="um-{{ $ls->id }}">{{ $ls->customer?->name ?? 'Subscription #'.$ls->subscription_id }}</span>
                @empty
                    <span class="text-gray-500">Semua subscription terpantau.</span>
                @endforelse
            </div>
        </div>
    @endif
</div>
