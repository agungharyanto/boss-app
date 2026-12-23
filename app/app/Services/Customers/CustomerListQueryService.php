<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\ServiceRegionVillage;
use Illuminate\Database\Eloquent\Builder;

/**
 * v0.30.1 — logika query Daftar Pelanggan (BOSS-006: di Service, bukan di
 * Livewire). Membangun query dengan pencarian + filter (status, Wilayah,
 * "perlu dicek", Owner Data) + pengurutan whitelist. Dipakai bersama oleh
 * komponen list DAN export CSV supaya keduanya PERSIS mengikuti filter/urutan
 * yang sama.
 *
 * Tenant: TIDAK pernah melepas global scope BelongsToTenant. Filter Owner
 * Data untuk id reseller tenant lain / nilai asal menghasilkan 0 baris
 * (reseller tenant-scoped) — tidak membuka data lintas tenant.
 *
 * Nilai kosong (NULL) SELALU di bawah pada kedua arah, memakai ekspresi
 * `(expr) IS NULL ASC` yang portabel PostgreSQL + SQLite (bukan `NULLS LAST`).
 * Tie-break `customers.id` supaya pagination stabil antar halaman.
 */
class CustomerListQueryService
{
    /** Kolom yang boleh diurutkan (whitelist server-side). */
    public const SORTABLE = ['cid', 'name', 'package', 'owner', 'status', 'renewed', 'due'];

    /**
     * @param  array{search?:string,status?:string,region?:string,needsReview?:bool,owner?:string,sort?:string,dir?:string}  $f
     */
    public function build(array $f, int $tenantId, bool $applyOwner = true): Builder
    {
        $query = Customer::query()
            ->when(($f['search'] ?? '') !== '', function (Builder $q) use ($f) {
                // Postgres LIKE case-sensitive → LOWER(...)+LIKE, portabel ke
                // sqlite (test) juga, tidak pakai ILIKE.
                $needle = '%'.mb_strtolower($f['search']).'%';
                $q->where(function (Builder $w) use ($needle) {
                    $w->whereRaw('LOWER(name) LIKE ?', [$needle])
                        ->orWhereRaw('LOWER(phone_number) LIKE ?', [$needle])
                        ->orWhereRaw("LOWER(COALESCE(cid, '')) LIKE ?", [$needle]);
                });
            })
            ->when(($f['status'] ?? '') !== '', fn (Builder $q) => $q->where('status', $f['status']))
            ->when(($f['region'] ?? '') !== '', fn (Builder $q) => $q->whereIn(
                'install_village_code',
                ServiceRegionVillage::where('tenant_id', $tenantId)
                    ->where('service_region_id', (int) $f['region'])
                    ->whereNotNull('village_code')
                    ->pluck('village_code')
            ))
            ->when($f['needsReview'] ?? false, fn (Builder $q) => $q->where('install_address_needs_review', true));

        if ($applyOwner) {
            $this->applyOwnerFilter($query, (string) ($f['owner'] ?? ''));
        }

        $this->applySort($query, (string) ($f['sort'] ?? ''), (string) ($f['dir'] ?? 'asc'));

        return $query;
    }

    /**
     * '' = Semua; 'direct' = Langsung (reseller_id NULL); selain itu id
     * reseller. Id reseller tenant lain / nilai asal → `reseller_id = <int>`
     * yang (karena global scope tenant tetap aktif + resellers tenant-scoped)
     * menghasilkan 0 baris, BUKAN membuka data lintas tenant.
     */
    private function applyOwnerFilter(Builder $query, string $owner): void
    {
        if ($owner === '') {
            return;
        }

        if ($owner === 'direct') {
            $query->whereNull('reseller_id');

            return;
        }

        $query->where('reseller_id', (int) $owner);
    }

    private function applySort(Builder $query, string $sort, string $dir): void
    {
        $dir = strtolower($dir) === 'desc' ? 'desc' : 'asc';

        if (! in_array($sort, self::SORTABLE, true)) {
            // Default: seperti sebelum v0.30.1 (terbaru dibuat dulu) + tie-break.
            $query->orderByDesc('customers.created_at')->orderByDesc('customers.id');

            return;
        }

        $expr = $this->sortExpression($sort);

        // NULL/kosong selalu di bawah pada KEDUA arah (portabel PG + SQLite).
        $query->orderByRaw("($expr) IS NULL ASC")
            ->orderByRaw("($expr) $dir")
            ->orderBy('customers.id'); // tie-break stabil antar halaman
    }

    /**
     * Ekspresi SQL untuk tiap kolom sortable. Untuk `renewed` & `due` memakai
     * subquery korelasi yang PERSIS mencerminkan nilai yang ditampilkan
     * (Diperpanjang = tgl bayar invoice lunas terakhir; Jatuh Tempo = due_date
     * invoice terbaru) dan berlaku untuk SELURUH data, bukan hanya halaman.
     */
    private function sortExpression(string $sort): string
    {
        return match ($sort) {
            'cid' => 'customers.cid',
            'name' => 'customers.name',
            'status' => 'customers.status',
            'package' => '(SELECT ppp_packages.name FROM ppp_packages WHERE ppp_packages.id = customers.ppp_package_id)',
            'owner' => '(SELECT resellers.name FROM resellers WHERE resellers.id = customers.reseller_id)',
            // Diperpanjang: tgl bayar invoice LUNAS terakhir (abaikan batal/belum lunas).
            'renewed' => "(SELECT MAX(invoices.paid_at) FROM invoices WHERE invoices.customer_id = customers.id AND invoices.status = 'paid')",
            // Jatuh Tempo: due_date invoice terbaru (semua status, sama dgn tampilan).
            'due' => '(SELECT MAX(invoices.due_date) FROM invoices WHERE invoices.customer_id = customers.id)',
            default => 'customers.id',
        };
    }
}
