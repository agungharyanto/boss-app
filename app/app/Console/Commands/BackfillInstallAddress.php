<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\Network\Outage\CustomerInstallAddressService;
use App\Support\Address\AddressParser;
use Illuminate\Console\Command;

/**
 * v0.10.6 — isi Alamat PEMASANGAN pelanggan lama dari parse alamat KTP
 * (install_same_as_ktp=true, needs_review=true). TIDAK mengubah alamat KTP.
 * Kecualikan 571/572/573/34 dan pelanggan yang SUDAH punya data pemasangan
 * (install_address_updated_at terisi). Dry-run default; --apply menulis.
 */
class BackfillInstallAddress extends Command
{
    protected $signature = 'customers:backfill-install-address {--tenant=1} {--apply}';

    protected $description = 'Backfill alamat pemasangan dari parse alamat KTP (dry-run default, --apply untuk menulis)';

    private const EXCLUDED = [34, 571, 572, 573];

    public function handle(CustomerInstallAddressService $service): int
    {
        $tenantId = (int) $this->option('tenant');
        $apply = (bool) $this->option('apply');

        $query = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotIn('id', self::EXCLUDED)
            ->whereNull('install_address_updated_at');

        $total = (clone $query)->count();
        $gotVillage = 0;
        $failed = 0;
        $examplesFail = [];
        $villages = [];

        foreach ($query->cursor() as $customer) {
            $parsed = AddressParser::parse($customer->address);
            if ($parsed['village'] !== null) {
                $gotVillage++;
                $norm = AddressParser::normalizeVillage($parsed['village']);
                $villages[$norm] = ($villages[$norm] ?? 0) + 1;
            } else {
                $failed++;
                if (count($examplesFail) < 10) {
                    $examplesFail[] = $customer->name.': '.mb_substr((string) $customer->address, 0, 60);
                }
            }

            if ($apply) {
                $service->backfillFromKtp($customer);
            }
        }

        arsort($villages);

        $this->info(($apply ? '[APPLY]' : '[DRY-RUN]')." backfill alamat pemasangan tenant {$tenantId}");
        $this->line("Kandidat (belum punya data pemasangan, kecuali dilindungi): {$total}");
        $this->line("Dapat desa: {$gotVillage} | gagal (needs_review tanpa desa): {$failed}");
        $this->line('--- 15 desa terbanyak ---');
        $i = 0;
        foreach ($villages as $v => $n) {
            $this->line("  {$v} ({$n})");
            if (++$i >= 15) {
                break;
            }
        }
        $this->line('--- 10 contoh gagal ---');
        foreach ($examplesFail as $f) {
            $this->line("  {$f}");
        }
        if (! $apply) {
            $this->warn('Dry-run — belum menulis. Tambahkan --apply untuk menyimpan.');
        }

        return self::SUCCESS;
    }
}
