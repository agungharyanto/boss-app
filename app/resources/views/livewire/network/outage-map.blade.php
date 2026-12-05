<div class="mx-auto max-w-4xl px-4 py-6">
    <div class="mb-4">
        <a href="{{ route('web.outage.index') }}" class="text-sm text-primary hover:underline">&larr; Kembali ke Gangguan</a>
        <h1 class="mt-2 text-lg font-semibold text-gray-900">Peta Gangguan {{ $code }}</h1>
        <p class="text-sm text-gray-600">{{ $incidentLabel }} · <span class="font-medium">{{ $incidentStatus }}</span></p>
    </div>

    @if ($points === [])
        <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            Belum ada titik ODP ber-GPS untuk insiden ini. Lokasi ditampilkan sebagai label saja.
        </div>
    @else
        <div
            wire:ignore
            x-data="outageMap({ points: @js($points) })"
            class="overflow-hidden rounded-md border border-gray-200"
        >
            <div x-ref="map" class="h-[60vh] min-h-80 w-full bg-gray-100" role="application" aria-label="Peta titik gangguan"></div>
        </div>

        <ul class="mt-4 space-y-2">
            @foreach ($points as $p)
                <li class="flex items-center justify-between rounded-md border border-gray-200 px-3 py-2 text-sm">
                    <span class="flex items-center gap-2">
                        <span class="inline-block h-3 w-3 rounded-full" style="background: {{ $p['color'] }}"></span>
                        {{ $p['label'] }}
                    </span>
                    <a href="{{ $p['maps'] }}" target="_blank" rel="noopener"
                        class="rounded bg-primary px-3 py-1 text-xs font-medium text-white hover:opacity-90">Navigasi</a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
