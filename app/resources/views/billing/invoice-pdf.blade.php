{{-- v0.13.5.2 — View PDF server-side (dompdf). Tata letak TABEL (bukan
     flexbox — dukungan flexbox dompdf lemah). Angka via partial bersama
     billing.partials.invoice-items-totals (sama dengan browser-print). Kop
     dari CompanyProfileService::resolveFor (fallback env terakhir di service).
     Semua data user di-escape Blade {{ }}. --}}
@php /** @var \App\Models\Invoice $invoice */ @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #1a1a1a; }
        .sheet { padding: 4mm; position: relative; z-index: 1; }
        h1 { font-size: 22px; letter-spacing: 2px; margin: 0; color: #111; }
        .muted { color: #6b7280; }
        .company-name { font-size: 15px; font-weight: 700; }
        .head { width: 100%; margin-bottom: 24px; }
        .head td { vertical-align: top; }
        .head td.right { text-align: right; }
        .parties { width: 100%; margin-bottom: 8px; }
        .parties td { vertical-align: top; width: 50%; }
        .meta td { padding: 2px 0; }
        .meta td:first-child { color: #6b7280; padding-right: 16px; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table.items th, table.items td { padding: 8px 6px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        table.items th { background: #f9fafb; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; }
        table.items td.num, table.items th.num { text-align: right; }
        .totals { margin-top: 16px; margin-left: auto; width: 260px; border-collapse: collapse; }
        .totals td { padding: 5px 0; }
        .totals td:last-child { text-align: right; }
        .totals tr.grand td { border-top: 2px solid #111; font-weight: 700; font-size: 14px; padding-top: 8px; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-weight: 700; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        .badge.paid { background: #dcfce7; color: #166534; }
        .badge.other { background: #fef9c3; color: #854d0e; }
        .footer { margin-top: 48px; color: #6b7280; font-size: 11px; border-top: 1px solid #e5e7eb; padding-top: 10px; }
        /* v0.13.5.5 revisi — stempel pelunasan jadi penanda DIAGONAL TRANSPARAN
           di BELAKANG isi. position:fixed → tak menggeser layout & tak menambah
           halaman (di luar alur normal); opacity rendah + warna hijau muda;
           rotate -32deg; z-index 0 di bawah .sheet (z-index 1) → teks/tabel/angka
           tetap di atas & terbaca. dompdf 3.x mendukung transform+opacity+fixed.
           transform-origin diset eksplisit (center) agar titik putar stabil. */
        .watermark {
            position: fixed;
            left: 0;
            top: 104mm;
            width: 100%;
            text-align: center;
            z-index: 0;
            color: #16a34a;
            opacity: 0.15;
            font-size: 120px;
            font-weight: 800;
            letter-spacing: 18px;
            transform: rotate(-32deg);
            transform-origin: 50% 50%;
        }
        /* v0.13.5.5.1 tambahan — watermark INVOICE per status (mekanisme sama
           dengan .watermark kuitansi; hanya override warna/opacity/ukuran).
           Opacity <= LUNAS (0.15) supaya kotak instruksi bayar/nomor rekening,
           tabel item, total & alamat tetap TERBACA di HP. Teks lebih panjang →
           font lebih kecil + letter-spacing lebih rapat agar tetap miring rapi,
           tidak melebar keluar halaman & tidak menambah halaman. */
        .watermark.wm-belum { color: #d97706; opacity: 0.12; font-size: 76px; letter-spacing: 6px; }
        .watermark.wm-batal { color: #6b7280; opacity: 0.12; font-size: 90px; letter-spacing: 10px; }
        /* v0.13.5.5.1 — mode KUITANSI dibuat jelas berbeda dari invoice. */
        .receipt-title { font-size: 28px; color: #166534; }
        .receipt-rule { border-top: 3px solid #16a34a; margin: 2px 0 12px; }
        .receipt-amount { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 9px 12px; font-size: 13px; color: #14532d; margin: 0 0 10px; }
        .logo { max-height: 56px; margin-bottom: 6px; }
        .pay-box { margin-top: 22px; border: 1px solid #e5e7eb; border-radius: 6px; padding: 10px 12px; font-size: 11px; }
        .pay-title { font-weight: 700; font-size: 11px; letter-spacing: .5px; text-transform: uppercase; color: #374151; margin-bottom: 4px; }
        .pay-method { margin-top: 4px; font-weight: 600; }
        .pay-line { margin-left: 4px; }
        @page { margin: 14mm; }
    </style>
</head>
<body>
    {{-- v0.13.5.5 — mode kuitansi (receipt). Default false supaya pemanggil
         lama (invoice biasa) tak berubah. --}}
    @php $isReceipt = ($receipt ?? false); @endphp
    {{-- v0.13.5.5.1 — watermark diagonal transparan di BELAKANG isi (position:fixed,
         z-index 0 di bawah .sheet) → tak menggeser layout / tak menambah halaman,
         isi tetap terbaca. Satu tempat bersama (tak diduplikasi):
           • KUITANSI  → "LUNAS" hijau (base .watermark, opacity 0.15).
           • Invoice Pending/Overdue → "BELUM LUNAS" kuning redup (selaras badge).
           • Invoice Cancelled → "DIBATALKAN" abu-abu.
           • Invoice Draft & Paid → TANPA watermark (Paid cukup badge "Lunas"). --}}
    @if ($isReceipt)
        <div class="watermark">LUNAS</div>
    @else
        @php
            $invoiceWatermark = match ($invoice->status->value) {
                'pending', 'overdue' => ['text' => 'BELUM LUNAS', 'class' => 'wm-belum'],
                'cancelled' => ['text' => 'DIBATALKAN', 'class' => 'wm-batal'],
                default => null, // draft & paid → tanpa watermark
            };
        @endphp
        @if ($invoiceWatermark !== null)
            <div class="watermark {{ $invoiceWatermark['class'] }}">{{ $invoiceWatermark['text'] }}</div>
        @endif
    @endif
    <div class="sheet">
        {{-- Badge status dalam bahasa Indonesia (lokal di view; enum label()
             tetap Inggris dan dipakai di tempat lain — tidak diubah). --}}
        @php
            $statusLabelId = match ($invoice->status->value) {
                'paid' => 'Lunas',
                'pending' => 'Belum Bayar',
                'overdue' => 'Terlambat',
                'cancelled' => 'Dibatalkan',
                'draft' => 'Draf',
                default => $invoice->status->label(),
            };
        @endphp
        <table class="head">
            <tr>
                <td>
                    @if ($logoDataUri)
                        <img class="logo" src="{{ $logoDataUri }}" alt="">
                    @endif
                    <div class="company-name">{{ $company['brand_name'] ?: $company['legal_name'] }}</div>
                    @if ($company['legal_name'] && $company['legal_name'] !== $company['brand_name'])
                        <div class="muted">{{ $company['legal_name'] }}</div>
                    @endif
                    @if ($company['address'])<div class="muted">{{ $company['address'] }}</div>@endif
                    @if ($company['email'])<div class="muted">{{ $company['email'] }}</div>@endif
                    @if (($company['cs'] ?? '') !== '')<div class="muted">CS: {{ $company['cs'] }}</div>@endif
                </td>
                <td class="right">
                    <h1 class="{{ $isReceipt ? 'receipt-title' : '' }}">{{ $isReceipt ? 'KUITANSI PEMBAYARAN' : 'INVOICE' }}</h1>
                    @if ($isReceipt)
                        <div class="muted">No. Kuitansi: <strong>{{ $invoice->invoice_number }}</strong></div>
                        <div class="muted" style="font-size:10px">Ref. Invoice: {{ $invoice->invoice_number }}</div>
                    @else
                        <div class="muted">{{ $invoice->invoice_number }}</div>
                    @endif
                    <div style="margin-top:6px">
                        <span class="badge {{ $invoice->status->value === 'paid' ? 'paid' : 'other' }}">{{ $statusLabelId }}</span>
                    </div>
                </td>
            </tr>
        </table>

        @if ($isReceipt)
            {{-- v0.13.5.5.1 — garis hijau tipis + kalimat jumlah diterima (khas
                 kuitansi). v0.27.2: Terbilang Indonesia kini dirender di partial
                 invoice-items-totals via App\Support\Terbilang (helper lokal,
                 bukan Number::spell yang keluar bahasa Inggris di ICU ini). --}}
            <div class="receipt-rule"></div>
            <div class="receipt-amount">Telah diterima pembayaran sebesar <strong>{{ 'Rp '.number_format((float) $invoice->grand_total, 0, ',', '.') }}</strong>.</div>
        @endif

        <table class="parties">
            <tr>
                <td>
                    <div class="muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.5px">{{ $isReceipt ? 'Diterima dari' : 'Ditagihkan kepada' }}</div>
                    <div style="font-weight:700;margin-top:2px">{{ $invoice->customer?->name ?? '—' }}</div>
                    @if ($invoice->customer?->address)<div class="muted">{{ $invoice->customer->address }}</div>@endif
                    @if ($invoice->customer?->phone_number)<div class="muted">{{ $invoice->customer->phone_number }}</div>@endif
                </td>
                <td>
                    <table class="meta">
                        @if ($isReceipt)
                            {{-- Kuitansi: ringkas pembayaran. TANPA "Tanggal terbit" & "Jatuh tempo". --}}
                            <tr><td>Tanggal bayar</td><td>{{ $invoice->paid_at?->translatedFormat('d M Y H:i') ?? '—' }}</td></tr>
                            <tr><td>Metode bayar</td><td>{{ $paymentMethod ?? 'Tidak tercatat' }}</td></tr>
                            <tr><td>Periode</td><td>{{ $invoice->period_start?->translatedFormat('d M Y') }} – {{ $invoice->period_end?->translatedFormat('d M Y') }}</td></tr>
                        @else
                            <tr><td>Tanggal terbit</td><td>{{ $invoice->generated_at?->translatedFormat('d M Y') }}</td></tr>
                            <tr><td>Jatuh tempo</td><td>{{ $invoice->due_date?->translatedFormat('d M Y') }}</td></tr>
                            <tr><td>Periode</td><td>{{ $invoice->period_start?->translatedFormat('d M Y') }} – {{ $invoice->period_end?->translatedFormat('d M Y') }}</td></tr>
                            @if ($invoice->paid_at)
                                <tr><td>Dibayar</td><td>{{ $invoice->paid_at?->translatedFormat('d M Y H:i') }}</td></tr>
                            @endif
                        @endif
                    </table>
                </td>
            </tr>
        </table>

        @include('billing.partials.invoice-items-totals', ['invoice' => $invoice])

        @php $pay = $payment ?? null; @endphp
        @if ($pay !== null && ! $isReceipt && ! in_array($invoice->status->value, ['paid', 'cancelled'], true))
            <div class="pay-box">
                <div class="pay-title">Cara Pembayaran</div>
                @if ($pay['manual']['enabled'] && count($pay['manual']['accounts']))
                    <div class="pay-method">Transfer Bank (manual):</div>
                    @foreach ($pay['manual']['accounts'] as $acc)
                        <div class="pay-line">&bull; {{ $acc['bank_name'] }} {{ $acc['account_number'] }} a.n. {{ $acc['account_holder'] }}@if ($acc['is_default']) <span class="muted">(utama)</span>@endif</div>
                    @endforeach
                @endif
                @if ($pay['gateway']['enabled'] && $pay['gateway']['link'])
                    <div class="pay-method">Bayar Online:</div>
                    <div class="pay-line">{{ $pay['gateway']['link'] }}</div>
                @endif
                @if ($pay['agent']['enabled'] && $pay['agent']['name'])
                    <div class="pay-method">Via Agen:</div>
                    <div class="pay-line">{{ $pay['agent']['name'] }}@if ($pay['agent']['contact']) ({{ $pay['agent']['contact'] }})@endif</div>
                @endif
                @if (($pay['cs'] ?? '') !== '')
                    <div class="pay-line muted">Konfirmasi: CS {{ $pay['cs'] }}</div>
                @endif
            </div>
        @endif

        <div class="footer">{{ $company['footer_note'] ?? '' }}</div>
    </div>
</body>
</html>
