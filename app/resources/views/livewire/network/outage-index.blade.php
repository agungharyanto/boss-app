@php use App\Enums\LinkStatus; use App\Enums\OutageEventKind; @endphp
<div class="p-4 sm:p-6 max-w-6xl mx-auto" @if(in_array($tab, ['active','history','tickets'])) wire:poll.30s @endif>
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-semibold text-[color:var(--color-text,#111827)]">Gangguan</h1>
    </div>

    {{-- Tabs --}}
    <div class="flex flex-wrap gap-2 mb-4 border-b border-gray-200">
        @foreach ([
            'active' => 'Aktif',
            'history' => 'Riwayat',
            'tickets' => 'Tiket',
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
                    @if ($selectedIncidentLocation)
                        <div class="text-sm text-gray-700 mt-1">📍 {{ $selectedIncidentLocation['label'] }}
                            @if ($selectedIncidentLocation['has_map'])
                                · <a href="{{ route('web.outage.map', ['code' => $selectedIncident->code]) }}" class="text-primary hover:underline">Lihat peta</a>
                            @endif
                        </div>
                    @endif
                    <div class="text-xs text-gray-500 mt-1">Sejak {{ $selectedIncident->opened_at?->translatedFormat('d M Y H:i') }} · {{ $selectedIncident->affected_count }} terdampak</div>
                </div>
                <button type="button" wire:click="closeDetail" class="text-sm text-gray-500 hover:underline">Tutup</button>
            </div>

            @if ($selectedIncident->group_state && $selectedIncident->group_state->value !== 'none')
                <div class="mt-3 rounded-md bg-indigo-50 border border-indigo-100 px-3 py-2 text-sm">
                    <span class="font-medium">Percakapan grup:</span>
                    <span>{{ $selectedIncident->group_state->label() }}</span>
                    @if ($selectedIncident->eta_at)
                        · <span>ETA {{ $selectedIncident->eta_at->translatedFormat('d M H:i') }}</span>
                    @endif
                    @if ($selectedIncident->cause)
                        · <span class="text-gray-600">{{ $selectedIncident->cause }}</span>
                    @endif
                    @php
                        $answeredBy = $selectedIncident->group_answered_by;
                    @endphp
                    @if (is_array($answeredBy) && ($answeredBy['technician_name'] ?? $answeredBy['push_name'] ?? $answeredBy['phone_last4'] ?? null))
                        · <span>Penjawab: {{ $answeredBy['technician_name'] ?? $answeredBy['push_name'] ?? ('…'.$answeredBy['phone_last4']) }}</span>
                    @endif
                    · <span class="text-xs text-gray-500">{{ $selectedIncident->group_messages_sent }} pesan terkirim</span>
                </div>
            @endif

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

            {{-- v0.10.4 — Notif pelanggan per tahap --}}
            @if ($customerNotices->isNotEmpty())
                <div class="mt-4 border-t pt-3">
                    <h3 class="text-sm font-semibold mb-2">Notif Pelanggan</h3>
                    @php
                        $stageLabels = ['started' => 'Perbaikan (started)', 'updated' => 'Update ETA (updated)', 'resolved' => 'Selesai (resolved)'];
                    @endphp
                    <div class="grid gap-3 md:grid-cols-3">
                        @foreach ($stageLabels as $stageKey => $stageLabel)
                            @php $rows = $customerNotices[$stageKey] ?? collect(); @endphp
                            <div class="border rounded-md p-2">
                                <div class="text-xs font-medium text-gray-700 mb-1">{{ $stageLabel }}</div>
                                @if ($rows->isEmpty())
                                    <div class="text-xs text-gray-400">—</div>
                                @else
                                    <div class="text-xs text-gray-600 mb-1">
                                        {{ $rows->where('decision', 'sent')->count() }} terkirim ·
                                        {{ $rows->where('decision', 'simulated')->count() }} simulasi ·
                                        {{ $rows->where('decision', 'skipped')->count() }} dilewati
                                    </div>
                                    <div class="space-y-0.5 max-h-40 overflow-auto">
                                        @foreach ($rows as $n)
                                            <div class="text-xs flex items-center justify-between gap-2" wire:key="notif-{{ $n->id }}">
                                                <span class="truncate">{{ $n->customer?->name ?? 'Pelanggan #'.$n->customer_id }}@if($n->is_test) <span class="text-amber-600">(uji)</span>@endif</span>
                                                <span class="shrink-0 {{ $n->decision === 'sent' ? 'text-green-600' : ($n->decision === 'simulated' ? 'text-blue-600' : 'text-gray-500') }}">
                                                    {{ $n->decision }}@if($n->reason) · {{ $n->reason }}@endif
                                                </span>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- v0.10.5 — Tiket --}}
            @php
                $tStatus = $selectedIncident->ticket_status;
                $tLabels = ['open' => 'Terbuka', 'in_progress' => 'Ditangani', 'done' => 'Selesai'];
                $tBadge = ['open' => 'bg-red-100 text-red-800', 'in_progress' => 'bg-amber-100 text-amber-800', 'done' => 'bg-green-100 text-green-800'];
            @endphp
            <div class="mt-4 border-t pt-3">
                <div class="flex items-center gap-2 mb-2">
                    <h3 class="text-sm font-semibold">Tiket</h3>
                    @if ($tStatus)
                        <span class="text-xs px-2 py-0.5 rounded {{ $tBadge[$tStatus] ?? 'bg-gray-100 text-gray-700' }}">{{ $tLabels[$tStatus] ?? $tStatus }}</span>
                        @if ($selectedIncident->ticket_assigned_label)
                            <span class="text-xs text-gray-600">· {{ $selectedIncident->ticket_assigned_label }}</span>
                        @endif
                    @else
                        <span class="text-xs text-gray-400">Belum ada tiket</span>
                    @endif
                </div>
                @can('outage.manage')
                    @if ($tStatus)
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <button type="button" wire:click="setTicketStatus('open')" class="text-xs px-2 py-1 border rounded hover:bg-gray-50">Terbuka</button>
                            <button type="button" wire:click="setTicketStatus('in_progress')" class="text-xs px-2 py-1 border rounded hover:bg-gray-50">Ditangani</button>
                            <button type="button" wire:click="setTicketStatus('done')" class="text-xs px-2 py-1 border rounded hover:bg-gray-50">Selesai</button>
                            <select wire:model="ticketAssignee" class="text-xs border-gray-300 rounded-md px-2 py-1">
                                <option value="">— Pilih penanggung jawab —</option>
                                @foreach ($assigneeOptions as $opt)
                                    <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="assignTicket" class="text-xs px-2 py-1 border rounded bg-primary text-white hover:opacity-90">Tetapkan</button>
                        </div>
                    @endif
                @endcan
            </div>

            {{-- v0.10.5 — Percakapan pelanggan (pertanyaan dua arah) --}}
            @if ($selectedConversations->isNotEmpty())
                <div class="mt-4 border-t pt-3">
                    <h3 class="text-sm font-semibold mb-2">Percakapan Pelanggan</h3>
                    @php
                        $convStateLabels = ['asked' => 'Ditanya', 'awaiting_followup' => 'Tanya ulang', 'answered_waiting' => 'Menunggu', 'closed' => 'Ditutup', 'expired' => 'Tanpa jawaban'];
                        $convAnswerLabels = ['power' => 'listrik padam', 'intentional' => 'sengaja dimatikan', 'none' => 'tidak tahu', 'unknown' => '—'];
                    @endphp
                    <div class="space-y-1 max-h-60 overflow-auto">
                        @foreach ($selectedConversations as $c)
                            <div class="text-xs flex items-center justify-between gap-2 border-b border-gray-50 pb-1" wire:key="conv-{{ $c->id }}">
                                <span class="truncate">{{ $c->customer?->name ?? 'Pelanggan #'.$c->customer_id }}@if($c->is_test) <span class="text-amber-600">(uji)</span>@endif</span>
                                <span class="shrink-0 text-gray-600">
                                    {{ $convStateLabels[$c->state] ?? $c->state }}
                                    @if ($c->answer) · {{ $convAnswerLabels[$c->answer] ?? $c->answer }}@endif
                                    @if ($c->eta_at) · ETA {{ $c->eta_at->translatedFormat('d M H:i') }}@endif
                                    @if ($c->ticket_triggered) · <span class="text-red-600">tiket</span>@endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    {{-- Tab: Tiket --}}
    @if ($tab === 'tickets')
        <div class="flex flex-wrap gap-2 mb-3">
            @foreach (['all' => 'Semua', 'open' => 'Terbuka', 'in_progress' => 'Ditangani', 'done' => 'Selesai'] as $fk => $fl)
                <button type="button" wire:click="$set('ticketFilter', '{{ $fk }}')" wire:key="tf-{{ $fk }}"
                    class="text-xs px-2 py-1 rounded border {{ $ticketFilter === $fk ? 'border-primary text-primary' : 'border-gray-200 text-gray-500' }}">{{ $fl }}</button>
            @endforeach
        </div>
        <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs text-gray-500">
                    <tr>
                        <th class="px-3 py-2">Kode</th>
                        <th class="px-3 py-2">Lokasi</th>
                        <th class="px-3 py-2">Terdampak</th>
                        <th class="px-3 py-2">Penanggung jawab</th>
                        <th class="px-3 py-2">Status Tiket</th>
                        <th class="px-3 py-2">Umur</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @php $tLabels = ['open' => 'Terbuka', 'in_progress' => 'Ditangani', 'done' => 'Selesai']; $tBadge = ['open' => 'bg-red-100 text-red-800', 'in_progress' => 'bg-amber-100 text-amber-800', 'done' => 'bg-green-100 text-green-800']; @endphp
                    @forelse ($ticketIncidents as $inc)
                        <tr class="border-t border-gray-100" wire:key="tkt-{{ $inc->id }}">
                            <td class="px-3 py-2 font-medium">{{ $inc->code }}</td>
                            <td class="px-3 py-2">{{ $inc->scope_type->label() }}: {{ $inc->scope_label }}</td>
                            <td class="px-3 py-2">{{ $inc->active_count ?? $inc->affected_count }}</td>
                            <td class="px-3 py-2 text-gray-600">{{ $inc->ticket_assigned_label ?? ($inc->assignedUser?->name ?? '—') }}</td>
                            <td class="px-3 py-2"><span class="text-xs px-2 py-0.5 rounded {{ $tBadge[$inc->ticket_status] ?? 'bg-gray-100 text-gray-700' }}">{{ $tLabels[$inc->ticket_status] ?? $inc->ticket_status }}</span></td>
                            <td class="px-3 py-2 text-gray-600">{{ $inc->ticket_opened_at?->diffForHumans() }}</td>
                            <td class="px-3 py-2"><button type="button" wire:click="openIncident({{ $inc->id }})" class="text-primary hover:underline text-sm">Detail</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">Tidak ada tiket.</td></tr>
                    @endforelse
                </tbody>
            </table>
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

    {{-- Tab: PPPoE Bermasalah (v0.10.2 — kelompok verifikasi/terverifikasi/external/manual) --}}
    @if ($tab === 'pppoe')
        @php
            $groups = [
                ['key' => 'check', 'title' => 'Verifikasi PPPoE', 'desc' => 'radacct down, VLAN 9 hidup — menunggu pembacaan modem.'],
                ['key' => 'issue', 'title' => 'Terverifikasi bermasalah', 'desc' => 'Modem terverifikasi tidak tersambung.'],
                ['key' => 'external', 'title' => 'Online di luar boss-radius', 'desc' => 'Modem Connected walau radacct down (mis. MixRadius) — tidak perlu aksi.'],
                ['key' => 'manual', 'title' => 'PPPoE tidak terpantau (VLAN 9 hidup)', 'desc' => 'Auth di luar boss-radius (x86/MixRadius) — internet jalan via jalur lain, TIDAK perlu tindakan. Antrean "perlu tindakan manual" hanya untuk pelanggan boss-radius.'],
            ];
        @endphp
        <div class="space-y-4">
            @foreach ($groups as $g)
                @php $rows = $pppoeGroups[$g['key']] ?? collect(); @endphp
                <div class="rounded-lg border border-gray-200 bg-white">
                    <div class="px-3 py-2 border-b border-gray-100">
                        <span class="text-sm font-semibold">{{ $g['title'] }}</span>
                        <span class="text-xs text-gray-400 ml-1">({{ $rows->count() }})</span>
                        <p class="text-xs text-gray-500">{{ $g['desc'] }}</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                                <tr>
                                    <th class="px-3 py-2">Pelanggan</th>
                                    <th class="px-3 py-2">Sejak</th>
                                    <th class="px-3 py-2">Diagnosis modem</th>
                                    <th class="px-3 py-2">VLAN 9 / Sumber</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $ls)
                                    <tr class="border-t border-gray-100" wire:key="pg-{{ $g['key'] }}-{{ $ls->id }}">
                                        <td class="px-3 py-2">
                                            <a href="{{ route('web.customers.show', $ls->customer_id) }}" class="text-primary hover:underline">{{ $ls->customer?->name ?? 'Subscription #'.$ls->subscription_id }}</a>
                                        </td>
                                        <td class="px-3 py-2 text-gray-600">{{ $ls->status_since?->translatedFormat('d M H:i') }}</td>
                                        <td class="px-3 py-2 text-gray-600 text-xs">{{ $ls->pppoeModemSummary() ?? '-' }}</td>
                                        <td class="px-3 py-2 text-gray-600 text-xs">{{ $ls->vlan9CheckedSummary() }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-3 py-4 text-center text-gray-400 text-xs">Tidak ada.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach

            <div class="rounded-lg border border-gray-200 bg-white p-3">
                <h3 class="text-sm font-semibold mb-2">Riwayat aksi self-check terbaru</h3>
                <ul class="space-y-1 text-xs">
                    @forelse ($recentSelfcheck as $a)
                        <li class="flex flex-wrap items-start gap-2" wire:key="sc-{{ $a->id }}">
                            <span class="text-gray-400 shrink-0">{{ $a->created_at->translatedFormat('d M H:i') }}</span>
                            <span class="shrink-0 font-medium">{{ $a->customer?->name ?? 'Cust #'.$a->customer_id }}</span>
                            <span class="shrink-0">{{ $a->stepLabel() }} · {{ $a->modeLabel() }} · {{ $a->resultLabel() }}</span>
                            @if ($a->reason)<span class="text-gray-500">— {{ $a->reason }}</span>@endif
                        </li>
                    @empty
                        <li class="text-gray-400">Belum ada aksi self-check.</li>
                    @endforelse
                </ul>
            </div>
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
        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="rounded-lg border border-green-200 bg-green-50 p-4">
                <div class="text-xs text-green-700">PPPoE + VLAN 9</div>
                <div class="text-2xl font-semibold text-green-800">{{ $coverage['by_source']['pppoe_vlan9'] ?? 0 }}</div>
            </div>
            <div class="rounded-lg border border-teal-200 bg-teal-50 p-4">
                <div class="text-xs text-teal-700">VLAN 9 saja (hidup, radacct tak terpantau)</div>
                <div class="text-2xl font-semibold text-teal-800">{{ $coverage['by_source']['vlan9_only'] ?? 0 }}</div>
            </div>
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-xs text-gray-500">Tanpa data (tidak terpantau)</div>
                <div class="text-2xl font-semibold">{{ $coverage['by_source']['no_data'] ?? 0 }}</div>
            </div>
        </div>

        <div class="mt-4 rounded-lg border border-gray-200 bg-white p-4">
            <h3 class="text-sm font-semibold mb-2">Pelanggan tanpa CRU ({{ $coverage['no_cru_count'] ?? 0 }})</h3>
            <p class="text-xs text-gray-500 mb-2">Tak punya perangkat ber-GenieACS/ConnectionRequestURL — tak bisa diprobe/CR. Butuh binding CPE dulu.</p>
            <div class="flex flex-wrap gap-2 text-sm text-gray-700">
                @forelse ($coverage['no_cru'] ?? [] as $ls)
                    <a href="{{ route('web.customers.show', $ls->customer_id) }}" class="px-2 py-1 bg-gray-100 rounded hover:bg-gray-200" wire:key="nc-{{ $ls->id }}">{{ $ls->customer?->name ?? 'Subscription #'.$ls->subscription_id }}</a>
                @empty
                    <span class="text-gray-500">Semua pelanggan punya CRU.</span>
                @endforelse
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
