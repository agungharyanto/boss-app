<?php

namespace App\Services\Customers;

use App\Models\CustomerLinkState;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * v0.30.1 — export CSV Daftar Pelanggan. Mengikuti PERSIS query (pencarian +
 * filter + urutan) dari CustomerListQueryService untuk SELURUH halaman.
 *
 * - Streaming per halaman (forPage) atas query yang SUDAH terurut → urutan
 *   terjaga, memori ringan, dan jumlah query TIDAK bertambah seiring jumlah
 *   pelanggan (eager pppPackage/reseller + batch invoice/link-state per
 *   halaman — bukan N+1 per baris).
 * - UTF-8 BOM, pemisah titik koma.
 * - Netralkan formula injection (sel diawali = + - @ TAB atau CR → prefiks ').
 * - TANPA NIK / kredensial apa pun.
 * - Log: user id, waktu, jumlah baris, filter aktif (TANPA isi data / kata
 *   pencarian).
 */
class CustomerCsvExportService
{
    private const PER_PAGE = 500;

    private const HEADERS = [
        'CID', 'Nama', 'Telepon', 'Alamat Pemasangan', 'Paket', 'Owner Data',
        'Status', 'Koneksi', 'Diperpanjang', 'Jatuh Tempo',
    ];

    /** Rank status link terburuk — sama dengan CustomerIndex. */
    private const LINK_RANK = [
        'down' => 6, 'suspect' => 5, 'pppoe_issue' => 4,
        'checking' => 3, 'online' => 2, 'unmonitored' => 1,
    ];

    /**
     * @param  array<string,mixed>  $logContext  filter aktif untuk log (TANPA kata pencarian)
     */
    public function download(Builder $query, string $filename, ?int $userId, array $logContext): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $userId, $logContext) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM
            fputcsv($out, self::HEADERS, ';');

            $rowCount = 0;
            $page = 0;

            do {
                $page++;
                /** @var \Illuminate\Database\Eloquent\Collection $rows */
                $rows = (clone $query)
                    ->with(['pppPackage:id,name', 'reseller:id,name'])
                    ->forPage($page, self::PER_PAGE)
                    ->get();

                $ids = $rows->pluck('id');

                // Batch (bukan N+1) — invoice terbaru by due_date + invoice
                // lunas terakhir by paid_at, link-state terburuk, per halaman.
                $latestByDue = Invoice::query()
                    ->whereIn('customer_id', $ids)
                    ->orderByDesc('due_date')
                    ->get(['customer_id', 'due_date'])
                    ->groupBy('customer_id');

                $latestPaid = Invoice::query()
                    ->whereIn('customer_id', $ids)
                    ->where('status', 'paid')
                    ->orderByDesc('paid_at')
                    ->get(['customer_id', 'paid_at'])
                    ->groupBy('customer_id');

                $linkStates = CustomerLinkState::query()
                    ->whereIn('customer_id', $ids)
                    ->get(['customer_id', 'status'])
                    ->groupBy('customer_id');

                foreach ($rows as $c) {
                    $due = optional($latestByDue->get($c->id))->first();
                    $paid = optional($latestPaid->get($c->id))->first();
                    $ls = $this->worstLinkLabel($linkStates->get($c->id));

                    fputcsv($out, array_map([$this, 'neutralize'], [
                        $c->cid ?? '',
                        $c->name,
                        $c->phone_number,
                        $c->install_address_detail ?? $c->address ?? '',
                        $c->pppPackage?->name ?? '',
                        $c->reseller?->name ?? 'Langsung',
                        $c->status->label(),
                        $ls,
                        $paid && $paid->paid_at ? $paid->paid_at->timezone('Asia/Jakarta')->toDateString() : '',
                        $due && $due->due_date ? $due->due_date->toDateString() : '',
                    ]), ';');
                    $rowCount++;
                }

                $lastCount = $rows->count();
            } while ($lastCount === self::PER_PAGE);

            fclose($out);

            Log::info('customers.export', [
                'user_id' => $userId,
                'at' => now()->toIso8601String(),
                'rows' => $rowCount,
                'filters' => $logContext, // tanpa kata pencarian / isi data
            ]);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * @param  Collection<int,CustomerLinkState>|null  $group
     */
    private function worstLinkLabel($group): string
    {
        if ($group === null || $group->isEmpty()) {
            return '';
        }

        $worst = $group->sortByDesc(fn ($ls) => self::LINK_RANK[$ls->status->value] ?? 0)->first();

        return $worst->status->label();
    }

    /**
     * Netralkan formula injection: sel yang diawali = + - @ TAB(0x09) atau
     * CR(0x0D) diprefiks apostrof supaya tidak dieksekusi spreadsheet.
     */
    private function neutralize(string|int|null $value): string
    {
        $s = (string) $value;

        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$s;
        }

        return $s;
    }
}
