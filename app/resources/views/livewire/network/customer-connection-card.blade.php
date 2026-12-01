@php use App\Enums\LinkStatus; @endphp
<div class="rounded-lg border border-gray-200 bg-white p-4">
    <h3 class="text-sm font-semibold mb-3">Koneksi</h3>

    @if (session('connection-card'))
        <div class="mb-2 rounded bg-green-50 text-green-800 px-2 py-1 text-xs">{{ session('connection-card') }}</div>
    @endif

    @if ($linkState)
        <dl class="grid grid-cols-2 gap-x-3 gap-y-2 text-sm">
            <dt class="text-gray-500">Status</dt>
            <dd>
                <span class="text-xs px-2 py-0.5 rounded {{ $linkState->status->badgeClasses() }}">{{ $linkState->status->label() }}</span>
                @if ($linkState->status_since)<span class="text-xs text-gray-400 ml-1">sejak {{ $linkState->status_since->translatedFormat('d M H:i') }}</span>@endif
            </dd>

            <dt class="text-gray-500">PPPoE</dt>
            <dd>{{ $linkState->pppoe_up ? 'Up' : 'Down' }} @if($linkState->pppoe_changed_at)<span class="text-xs text-gray-400">({{ $linkState->pppoe_changed_at->translatedFormat('d M H:i') }})</span>@endif</dd>

            <dt class="text-gray-500">VLAN / Port NAS</dt>
            <dd>{{ $linkState->nas_port_id ?? '-' }}</dd>

            <dt class="text-gray-500">VLAN 9 terakhir dicek</dt>
            <dd>{{ $linkState->vlan9_checked_at?->translatedFormat('d M H:i') ?? 'belum' }} ({{ $linkState->vlan9_state?->label() ?? '-' }})</dd>

            @php
                $mac = optional(\App\Models\CpeDevice::withoutGlobalScopes()->where('customer_id', $linkState->customer_id)->whereNotNull('mgmt_mac')->first())->mgmt_mac;
            @endphp
            <dt class="text-gray-500">MAC manajemen</dt>
            <dd class="font-mono text-xs">{{ $mac ?? '-' }}</dd>

            @if ($linkState->current_incident_id && $linkState->currentIncident)
                <dt class="text-gray-500">Insiden aktif</dt>
                <dd><a href="{{ route('web.outage.index') }}" class="text-primary hover:underline">{{ $linkState->currentIncident->code }}</a></dd>
            @endif
        </dl>
    @else
        <p class="text-sm text-gray-500">Belum ada data koneksi (menunggu siklus evaluasi).</p>
    @endif

    {{-- Port ODP --}}
    <div class="mt-4 pt-3 border-t border-gray-100">
        <div class="text-xs text-gray-500 mb-1">Port ODP</div>
        @if ($boundPort)
            <div class="flex items-center justify-between text-sm">
                <span>{{ optional($boundPort->odp)->code ?? 'ODP #'.$boundPort->odp_id }} — Port {{ $boundPort->port_number }}</span>
                @if ($canManage)
                    <button type="button" wire:click="unbindPort({{ $boundPort->id }})" wire:confirm="Lepas port ODP dari pelanggan ini?" class="text-red-600 hover:underline text-xs">Lepas</button>
                @endif
            </div>
        @elseif ($canManage)
            <div class="flex flex-col sm:flex-row gap-2">
                <select wire:model.live="selectedOdpId" class="border-gray-300 rounded-md text-sm">
                    <option value="">-- Pilih ODP --</option>
                    @foreach ($odps as $odp)
                        <option value="{{ $odp->id }}">{{ $odp->code ?? $odp->name ?? ('ODP #'.$odp->id) }}</option>
                    @endforeach
                </select>
                <select wire:model="selectedPortId" class="border-gray-300 rounded-md text-sm" @disabled($selectedOdpId === null)>
                    <option value="">-- Port tersedia --</option>
                    @foreach ($availablePorts as $p)
                        <option value="{{ $p->id }}">Port {{ $p->port_number }}</option>
                    @endforeach
                </select>
                <button type="button" wire:click="bindPort" class="px-3 py-1.5 text-sm bg-primary text-white rounded-md" @disabled($selectedPortId === null)>Ikat</button>
            </div>
            @error('selectedPortId')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
        @else
            <span class="text-sm text-gray-500">Belum terikat.</span>
        @endif
    </div>
</div>
