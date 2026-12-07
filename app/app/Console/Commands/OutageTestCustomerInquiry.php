<?php

namespace App\Console\Commands;

use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Customer;
use App\Models\CustomerLinkState;
use App\Models\OutageCustomerConversation;
use App\Models\OutageCustomerNotification;
use App\Models\OutageIncident;
use App\Models\OutageIncidentCounter;
use App\Models\OutageIncidentCustomer;
use App\Models\OutageIncidentEvent;
use App\Models\OutageSetting;
use App\Models\WorkOrderDispatchSettings;
use App\Services\Network\Outage\OutageCustomerConversationService;
use App\Services\Network\Outage\OutageCustomerInquiryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * v0.10.5 — uji pertanyaan dua arah ke pelanggan TANPA menyentuh nomor
 * pelanggan nyata.
 *
 * Tanpa opsi: membuat SATU insiden TEST (scope=customer, scope_label berawalan
 * "TEST", held=true) + 1 pelanggan contoh (down_at di masa lalu → lewat
 * debounce), lalu mengirim pertanyaan ke NOMOR UJI tenant (Mode Uji) — maks
 * test_max_inquiry_per_incident (default 1) per insiden TEST.
 *
 * --resolve : anggap pulih (held→false, Resolved) lalu tick → kirim "normal
 *             kembali" ke percakapan TEST yang masih terbuka.
 * --cleanup : hapus semua insiden TEST inquiry + percakapan + jejak notifikasi.
 */
class OutageTestCustomerInquiry extends Command
{
    protected $signature = 'outage:test-customer-inquiry {--tenant=1} {--resolve} {--cleanup}';

    protected $description = 'Buat insiden TEST (ditahan) + kirim pertanyaan dua arah ke nomor uji; --resolve untuk pulih, --cleanup untuk hapus';

    private const LABEL = 'TEST — Uji Pertanyaan Pelanggan';

    public function handle(OutageCustomerInquiryService $inquiry, OutageCustomerConversationService $conversation): int
    {
        $tenantId = (int) $this->option('tenant');

        if ($this->option('cleanup')) {
            return $this->cleanup($tenantId);
        }

        if ($this->option('resolve')) {
            return $this->resolve($tenantId, $conversation);
        }

        $member = $this->pickExampleCustomer($tenantId);
        if ($member === null) {
            $this->error('Tidak ada pelanggan ber-subscription (di luar yang dilindungi) untuk contoh — tak bisa menguji.');

            return self::FAILURE;
        }

        $code = $this->nextCode($tenantId);

        $debounce = OutageSetting::forTenant($tenantId)->inquiry_debounce_minutes;

        $incident = OutageIncident::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'scope_type' => OutageScopeType::Customer->value,
            'scope_key' => 'test-cust-'.$code,
            'scope_label' => self::LABEL,
            'status' => OutageStatus::Open->value,
            'verified' => true,
            'held' => true,
            'affected_count' => 1,
            'opened_at' => now(),
        ]);

        OutageIncidentCustomer::create([
            'incident_id' => $incident->id,
            'customer_id' => $member['customer_id'],
            'subscription_id' => $member['subscription_id'],
            'down_at' => now()->subMinutes($debounce + 5), // lewat debounce
        ]);

        OutageIncidentEvent::create([
            'incident_id' => $incident->id,
            'occurred_at' => now(),
            'actor_type' => 'system',
            'kind' => 'opened',
            'body' => "Insiden TEST {$code} dibuka (uji pertanyaan pelanggan, ditahan).",
        ]);

        $this->info("Insiden TEST dibuat: {$code} (id={$incident->id}, held).");
        $this->line('Pelanggan contoh: '.$member['name'].' (pertanyaan → nomor uji …'.substr((string) ($member['test_recipient'] ?? ''), -4).')');

        $res = $inquiry->triggerForIncident($incident);
        $this->info("Kirim: terkirim={$res['sent']} simulasi={$res['simulated']} dilewati={$res['skipped']}");

        if ($res['sent'] > 0) {
            $this->info('Pertanyaan terkirim ke nomor uji. Uji dari HP: balas "1"/"2"/"4"/"xyz". Lalu outage:test-customer-inquiry --resolve, lalu --cleanup.');
        } elseif ($res['simulated'] > 0) {
            $this->warn('Tercatat simulasi (bukan TEST?) — periksa scope_label/held.');
        } else {
            $this->warn('Tidak terkirim — cek nomor uji (invoice_pdf_test_recipient), template outage_customer_inquiry aktif, dan mode notif ≠ off.');
        }

        return self::SUCCESS;
    }

    /**
     * @return array{customer_id: int, subscription_id: int, name: string, test_recipient: ?string}|null
     */
    private function pickExampleCustomer(int $tenantId): ?array
    {
        $protected = [34, 571, 572, 573];

        $state = CustomerLinkState::query()
            ->where('tenant_id', $tenantId)
            ->whereNotIn('customer_id', $protected)
            ->orderBy('customer_id')
            ->first(['customer_id', 'subscription_id']);

        if ($state === null) {
            return null;
        }

        $customer = Customer::withoutGlobalScopes()->find($state->customer_id);
        if ($customer === null) {
            return null;
        }

        return [
            'customer_id' => (int) $state->customer_id,
            'subscription_id' => (int) $state->subscription_id,
            'name' => $customer->name,
            'test_recipient' => WorkOrderDispatchSettings::forTenant($tenantId)->invoice_pdf_test_recipient,
        ];
    }

    private function nextCode(int $tenantId): string
    {
        return DB::transaction(function () use ($tenantId) {
            OutageIncidentCounter::firstOrCreate(['tenant_id' => $tenantId], ['next_number' => 1]);
            $c = OutageIncidentCounter::where('tenant_id', $tenantId)->lockForUpdate()->first();
            $n = $c->next_number;
            $c->update(['next_number' => $n + 1]);

            return 'G'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });
    }

    private function resolve(int $tenantId, OutageCustomerConversationService $conversation): int
    {
        $held = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_label', self::LABEL)
            ->where('held', true)
            ->get();

        if ($held->isEmpty()) {
            $this->warn('Tidak ada insiden TEST pertanyaan yang ditahan untuk di-resolve.');

            return self::SUCCESS;
        }

        foreach ($held as $incident) {
            $incident->update([
                'held' => false,
                'status' => OutageStatus::Resolved->value,
                'resolved_at' => now(),
                'affected_count' => 0,
            ]);
            // Tandai anggota pulih supaya recoveredFor konsisten.
            OutageIncidentCustomer::where('incident_id', $incident->id)->update(['recovered_at' => now()]);
            OutageIncidentEvent::create([
                'incident_id' => $incident->id,
                'occurred_at' => now(),
                'actor_type' => 'system',
                'kind' => 'resolved',
                'body' => "Insiden TEST {$incident->code} di-resolve manual (uji).",
            ]);
            $this->info("Insiden TEST {$incident->code} di-resolve.");
        }

        $res = $conversation->tick($tenantId);
        $this->info("tick: tutup={$res['closed']}");

        return self::SUCCESS;
    }

    private function cleanup(int $tenantId): int
    {
        $incidents = OutageIncident::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('scope_label', self::LABEL)
            ->get();

        $n = 0;
        foreach ($incidents as $incident) {
            OutageCustomerConversation::where('incident_id', $incident->id)->delete();
            OutageCustomerNotification::where('incident_id', $incident->id)->delete();
            OutageIncidentEvent::where('incident_id', $incident->id)->delete();
            DB::table('outage_incident_customers')->where('incident_id', $incident->id)->delete();
            $incident->delete();
            $n++;
        }

        $this->info("Dihapus {$n} insiden TEST pertanyaan (beserta percakapan + jejak).");

        return self::SUCCESS;
    }
}
