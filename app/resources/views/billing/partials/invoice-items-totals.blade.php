{{-- v0.13.5.2 — SATU sumber angka invoice (line items + totals) dipakai
     bersama oleh browser-print (invoice-print-standard) dan PDF server-side
     (invoice-pdf). Semua angka dibaca dari field tersimpan Invoice / lineItems
     — tidak ada perhitungan ganda di dua tempat. Kelas CSS (.items/.totals)
     didefinisikan di <style> masing-masing view induk. --}}
@php
    /** @var \App\Models\Invoice $invoice */
    $rp = fn ($n) => 'Rp '.number_format((float) $n, 0, ',', '.');
    $taxRate = (float) $invoice->subtotal > 0
        ? round((float) $invoice->tax_total / (float) $invoice->subtotal * 100, 2)
        : 0;
@endphp
<table class="items">
    <thead>
        <tr>
            <th style="width:50%">Deskripsi</th>
            <th class="num">Qty</th>
            <th class="num">Harga</th>
            <th class="num">Jumlah</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($invoice->lineItems as $item)
            <tr>
                <td>{{ $item->description }}</td>
                <td class="num">{{ (int) $item->quantity }}</td>
                <td class="num">{{ $rp($item->unit_price) }}</td>
                <td class="num">{{ $rp($item->line_total) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Tidak ada item.</td></tr>
        @endforelse
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal (DPP)</td><td>{{ $rp($invoice->subtotal) }}</td></tr>
    <tr><td>PPN ({{ rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.') }}%)</td><td>{{ $rp($invoice->tax_total) }}</td></tr>
    <tr class="grand"><td>Total</td><td>{{ $rp($invoice->grand_total) }}</td></tr>
</table>

{{-- v0.27.2 — Terbilang (di bawah Total, invoice & kuitansi) --}}
<div style="margin-top:6px;font-style:italic;font-size:11px;color:#374151">
    Terbilang: {{ \App\Support\Terbilang::rupiah($invoice->grand_total) }}
</div>

{{-- v0.27.2 — info "sudah dibayar di lapangan" (tidak termasuk total):
     subscription_charges settled_externally yang tertaut invoice ini. --}}
@php
    $settledInfo = ($invoice->relationLoaded('subscriptionCharges')
            ? $invoice->subscriptionCharges
            : $invoice->subscriptionCharges()->get())
        ->filter(fn ($c) => $c->status === \App\Enums\SubscriptionChargeStatus::SettledExternally);
@endphp
@if ($settledInfo->isNotEmpty())
    <div style="margin-top:10px;border:1px solid #e5e7eb;border-radius:6px;padding:8px 10px;font-size:11px;color:#374151">
        <div style="font-weight:700;margin-bottom:3px">Sudah dibayar di lapangan (tidak termasuk total)</div>
        @foreach ($settledInfo as $c)
            <div>{{ $c->type->label() }}: {{ $rp($c->amount) }}</div>
        @endforeach
    </div>
@endif
