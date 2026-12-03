<div class="bg-white rounded-lg shadow p-4 mt-4">
    <h2 class="text-sm font-semibold text-gray-700 mb-3">Port ODP &amp; Pelanggan</h2>

    @if (session('odp-port-ok'))
        <div class="mb-2 rounded bg-green-50 text-green-800 px-2 py-1 text-xs">{{ session('odp-port-ok') }}</div>
    @endif
    @if (session('odp-port-error'))
        <div class="mb-2 rounded bg-red-50 text-red-800 px-2 py-1 text-xs">{{ session('odp-port-error') }}</div>
    @endif

    @if ($canManage)
        <div class="mb-3">
            @if ($selectedCustomerName)
                <div class="flex items-center gap-2 text-sm">
                    <span>Pelanggan dipilih: <strong>{{ $selectedCustomerName }}</strong></span>
                    <button type="button" wire:click="clearSelection" class="text-xs text-gray-500 hover:underline">ganti</button>
                </div>
            @else
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari pelanggan (nama/CID) untuk diikat..." class="w-full border-gray-300 rounded-md text-sm">
                @if ($results->isNotEmpty())
                    <div class="mt-1 border border-gray-200 rounded-md divide-y max-h-48 overflow-auto">
                        @foreach ($results as $r)
                            <button type="button" wire:key="res-{{ $r->id }}" wire:click="selectCustomer({{ $r->id }})" class="block w-full text-left px-3 py-1.5 text-sm hover:bg-gray-50">
                                {{ $r->name }} <span class="text-xs text-gray-400 font-mono">{{ $r->cid ?? '' }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 text-left text-xs text-gray-500">
                <tr>
                    <th class="px-3 py-2">Port</th>
                    <th class="px-3 py-2">Status</th>
                    <th class="px-3 py-2">Pelanggan</th>
                    <th class="px-3 py-2">ONT (Serial)</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($ports as $port)
                    @php
                        $sub = $port->subscription;
                        $cust = $sub?->customer;
                        $ont = $cust?->cpeDevices->first();
                    @endphp
                    <tr class="border-t border-gray-100" wire:key="port-{{ $port->id }}">
                        <td class="px-3 py-2 font-medium">{{ $port->port_number }}</td>
                        <td class="px-3 py-2">{{ $port->status->value }}</td>
                        <td class="px-3 py-2">{{ $cust?->name ?? '-' }}</td>
                        <td class="px-3 py-2 font-mono text-xs">{{ $ont?->serial_number ?? '-' }}</td>
                        <td class="px-3 py-2 text-right">
                            @if ($canManage)
                                @if ($port->subscription_id)
                                    <button type="button" wire:click="unbind({{ $port->id }})" wire:confirm="Lepas port {{ $port->port_number }}?" class="text-red-600 hover:underline text-xs">Lepas</button>
                                @elseif ($selectedCustomerId)
                                    <button type="button" wire:click="bind({{ $port->id }})" class="text-primary hover:underline text-xs">Ikat ke {{ $selectedCustomerName }}</button>
                                @else
                                    <span class="text-xs text-gray-400">pilih pelanggan dulu</span>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
