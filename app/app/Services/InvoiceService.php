<?php

namespace App\Services;

use App\Enums\DeviceOwnership;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionChargeStatus;
use App\Exceptions\InvalidInvoiceStatusTransitionException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Services\Tax\TaxCalculationService;
use App\Support\Billing\ManualPaymentInput;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private readonly TaxCalculationService $taxService,
        private readonly InvoiceNumberService $numberService,
        private readonly CommissionLedgerMaturityService $commissionMaturity,
    ) {}

    /**
     * Computes $subscription's next unbilled period (from its last invoice's
     * period_end, or started_at if it has none yet) and generates an
     * invoice for it. Idempotent: if an invoice already exists for that
     * exact period (the DB unique constraint on subscription_id+period_start
     * +period_end is the hard safety net), the EXISTING invoice is returned
     * instead of creating a duplicate — safe to call repeatedly from a
     * scheduled job without double-billing a customer.
     *
     * Known limitation (deferred to a later sprint, not silently dropped):
     * no proration — a subscription that starts/stops mid-period is still
     * billed for the full period.
     */
    public function generateNextForSubscription(Subscription $subscription): Invoice
    {
        [$periodStart, $periodEnd, $dueDate] = $this->resolvePeriod($subscription);

        return $this->generateForPeriod($subscription, $periodStart, $periodEnd, $dueDate);
    }

    /**
     * STABLE CONTRACT (RULE from v0.3.3, see CLAUDE.md "Tax engine
     * integration contract"): every invoice generation calls
     * TaxCalculationService::calculateForAmount() then ::writeLedgerEntry()
     * — never re-derive tax manually, never re-query reseller_tax_policies
     * directly, never recompute grand_total by hand
     * ($breakdown->grandTotal is authoritative).
     *
     * writeLedgerEntry() is called exactly ONCE per invoice here — it
     * internally writes one reseller_tax_ledger row per TaxBreakdown
     * component (see its own PHPDoc), which is the correct snapshot
     * behavior, not a bug: rate_applied/burden_applied per component must
     * stay reconstructable even if tax_components/reseller_tax_policies
     * change later.
     *
     * Idempotent regardless of caller: if an invoice already exists for
     * this exact subscription+period, the EXISTING invoice is returned
     * instead of creating a duplicate (checked inside the same transaction
     * as the insert, so this is also safe under concurrent calls — the
     * DB's unique constraint on subscription_id+period_start+period_end is
     * the last-resort backstop, not the primary guard).
     *
     * Sprint "perpanjang-invoice-asli-cetak" — 3 param opsional, semua
     * default menjaga perilaku lama untuk ke-3 pemanggil subscription-based
     * (GenerateDueInvoices, generateNextForSubscription, API generate):
     *  - $overrideAmount / $overrideDescription: dipakai aksi "Perpanjang"
     *    (SubscriptionRenewalService) supaya subtotal + line item berasal
     *    dari `PppPackage.sell_price`/`name` SAAT perpanjang, bukan dari
     *    `subscription.monthly_amount`/`name` (yang, untuk subscription
     *    "Perpanjangan Manual" tersembunyi, sengaja 0/generik).
     *  - $applyTax = false: lewati tax engine sepenuhnya (tax_total=0,
     *    grand_total=subtotal, TIDAK menulis reseller_tax_ledger) — dipakai
     *    saat `customers.tax_billable = false` (checklist PPN mati). Kontrak
     *    tax v0.3.3 tetap utuh untuk $applyTax=true.
     *
     * v0.27.2 — $includeSubscriptionExtras (default TRUE): setelah baris paket,
     * tambahkan (a) baris "Biaya Sewa Perangkat" bila device_ownership=loaned &
     * device_monthly_rent>0 (di SETIAP invoice periode), (b) satu baris per
     * subscription_charge status pending (lalu charge → billed + invoice_id +
     * billed_at), (c) charges settled_externally yang belum punya invoice_id
     * TIDAK jadi line item & TIDAK masuk subtotal/pajak, hanya ditautkan ke
     * invoice ini agar tampil sekali sebagai info. Base pajak = jumlah SEMUA
     * line item (paket + sewa + charges pending). Baris charges dikunci
     * lockForUpdate TANPA agregat (pelajaran v0.27.1: FOR UPDATE + aggregate
     * ditolak PostgreSQL) agar tidak tertagih dua kali. Pemanggil migrasi/
     * Perpanjang yang $overrideAmount-nya sudah total penuh mengirim FALSE.
     * Pelanggan eksisting (sewa 0, tanpa charges) → tetap 1 baris, total sama.
     */
    public function generateForPeriod(
        Subscription $subscription,
        Carbon $periodStart,
        Carbon $periodEnd,
        Carbon $dueDate,
        ?float $overrideAmount = null,
        ?string $overrideDescription = null,
        bool $applyTax = true,
        bool $includeSubscriptionExtras = true,
    ): Invoice {
        return DB::transaction(function () use ($subscription, $periodStart, $periodEnd, $dueDate, $overrideAmount, $overrideDescription, $applyTax, $includeSubscriptionExtras) {
            // whereDate() — a plain where() string-compares the raw stored
            // value, which can carry a time suffix depending on driver (see
            // TaxCalculationService::calculateForAmount for the full
            // explanation); whereDate() compares the date part only,
            // reliably across drivers.
            $existing = Invoice::where('subscription_id', $subscription->id)
                ->whereDate('period_start', $periodStart->toDateString())
                ->whereDate('period_end', $periodEnd->toDateString())
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $reseller = $subscription->reseller;
            $packageAmount = $overrideAmount ?? (float) $subscription->monthly_amount;
            $packageDescription = $overrideDescription ?? $subscription->name;

            // Baris paket selalu ada (baris pertama).
            $lineItems = [[
                'description' => $packageDescription,
                'quantity' => 1,
                'unit_price' => $packageAmount,
                'line_total' => $packageAmount,
            ]];

            /** @var list<SubscriptionCharge> $chargesToBill */
            $chargesToBill = [];
            /** @var list<SubscriptionCharge> $settledToAttach */
            $settledToAttach = [];

            if ($includeSubscriptionExtras) {
                // (a) Sewa perangkat — loaned & rent>0.
                $ownership = $subscription->device_ownership ?? DeviceOwnership::Loaned;
                if ($ownership === DeviceOwnership::Loaned && (float) $subscription->device_monthly_rent > 0) {
                    $rent = (float) $subscription->device_monthly_rent;
                    $lineItems[] = [
                        'description' => 'Biaya Sewa Perangkat',
                        'quantity' => 1,
                        'unit_price' => $rent,
                        'line_total' => $rent,
                    ];
                }

                // (b)/(c) charges belum tertagih — KUNCI BARIS (lockForUpdate
                // TANPA agregat) di bawah transaksi yang sama → tak tertagih
                // dua kali bila dua generate konkuren.
                $charges = SubscriptionCharge::where('subscription_id', $subscription->id)
                    ->whereIn('status', [
                        SubscriptionChargeStatus::Pending->value,
                        SubscriptionChargeStatus::SettledExternally->value,
                    ])
                    ->whereNull('invoice_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($charges as $charge) {
                    if ($charge->status === SubscriptionChargeStatus::Pending) {
                        $amount = (float) $charge->amount;
                        $lineItems[] = [
                            'description' => $charge->type->label(),
                            'quantity' => 1,
                            'unit_price' => $amount,
                            'line_total' => $amount,
                        ];
                        $chargesToBill[] = $charge;
                    } else {
                        // settled_externally → info saja, bukan line item/total.
                        $settledToAttach[] = $charge;
                    }
                }
            }

            $baseAmount = (float) array_sum(array_column($lineItems, 'line_total'));

            $breakdown = $applyTax
                ? $this->taxService->calculateForAmount($reseller, $baseAmount, $periodStart)
                : null;

            $invoiceNumber = $this->numberService->next($subscription->tenant_id, $reseller, $periodStart);

            $invoice = Invoice::create([
                'tenant_id' => $subscription->tenant_id,
                'customer_id' => $subscription->customer_id,
                'subscription_id' => $subscription->id,
                'reseller_id' => $reseller?->id,
                'invoice_number' => $invoiceNumber,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'due_date' => $dueDate,
                'status' => InvoiceStatus::Draft,
                'subtotal' => $breakdown?->baseAmount ?? $baseAmount,
                'tax_total' => $breakdown?->totalTax ?? 0,
                'grand_total' => $breakdown?->grandTotal ?? $baseAmount,
                'generated_at' => now(),
            ]);

            foreach ($lineItems as $line) {
                $invoice->lineItems()->create([
                    'tenant_id' => $subscription->tenant_id,
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $line['line_total'],
                ]);
            }

            // (b) charges pending → billed (read-only) + tautkan invoice.
            foreach ($chargesToBill as $charge) {
                $charge->update([
                    'status' => SubscriptionChargeStatus::Billed,
                    'invoice_id' => $invoice->id,
                    'billed_at' => now(),
                ]);
            }

            // (c) settled_externally → tautkan invoice_id (status TETAP) agar
            // rinciannya tampil sekali sebagai info di invoice ini.
            foreach ($settledToAttach as $charge) {
                $charge->update(['invoice_id' => $invoice->id]);
            }

            if ($breakdown !== null) {
                $this->taxService->writeLedgerEntry($breakdown, $reseller, Invoice::class, $invoice->id, $periodStart, 'system');
            }

            // ->load() (not ->fresh()) deliberately — fresh() returns a
            // brand-new model instance queried from the DB, which resets
            // wasRecentlyCreated to false. Callers (GenerateDueInvoices)
            // rely on that flag to tell "just created" apart from "already
            // existed" without an extra query.
            return $invoice->load(['lineItems', 'subscriptionCharges']);
        });
    }

    /**
     * Auto-issues a freshly generated invoice — used by the scheduled
     * generation command, which has no manual review step. Admin-created
     * invoices (if ever added) could stay 'draft' longer before this is
     * called explicitly.
     */
    public function markPending(Invoice $invoice): Invoice
    {
        return $this->transition($invoice, InvoiceStatus::Pending);
    }

    /**
     * SATU-SATUNYA titik transisi invoice → LUNAS (3 pemanggil: PATCH manual
     * v0.3.4 / "Tandai Lunas" UI, webhook Xendit v0.3.5, RenewalInvoiceService
     * v0.9.12).
     *
     * v0.13.5.5 (T3) — markPaid() TIDAK LAGI mengirim WhatsApp payment_received
     * otomatis (keputusan Agung, Opsi 2). Parameter lama `$notifyCustomer`
     * dihapus (tak terpakai lagi). Kirim kuitansi ke pelanggan sekarang MANUAL
     * saja lewat `InvoicePdfSendService::sendReceiptManually()` (jalur satu-
     * satunya yang boleh memakai event PaymentReceived — lewat konteks kirim
     * manual). Pengiriman otomatis (sweep) = T5, belum dibangun.
     *
     * v0.13.5.5 (T4) — bila `$payment` disertakan DAN membawa metode, tulis
     * SATU baris `payments` LUNAS (amount = grand_total) untuk invoice ini.
     * Idempoten: kalau sudah ada baris LUNAS (mis. baris Xendit), tidak membuat
     * duplikat. Perpanjang (RenewalInvoiceService) & migrasi
     * (PppoeVlan10MigrationService) memanggil TANPA `$payment` → tidak menulis
     * baris, persis perilaku lamanya. Xendit menulis/menandai barisnya sendiri
     * di PaymentService (bukan lewat sini).
     */
    public function markPaid(Invoice $invoice, ?ManualPaymentInput $payment = null): Invoice
    {
        $invoice = $this->transition($invoice, InvoiceStatus::Paid);
        $invoice->update(['paid_at' => now()]);
        $invoice = $invoice->fresh();

        // v0.9.5 — pematangan komisi otomatis: baris commission_ledger Pending
        // milik pelanggan invoice ini yang sudah punya `amount` (v0.9.4) naik
        // jadi Eligible. Aman & idempoten: transition() sudah menjamin markPaid()
        // hanya bisa "menang" sekali (Paid→Paid ditolak), jadi hook ini tidak
        // pernah double-matang. Tidak menyentuh subscriptions / SubscriptionService
        // / GenerateDueInvoices — murni membaca $invoice->customer_id.
        $this->commissionMaturity->matureForPaidInvoice($invoice);

        if ($payment !== null && $payment->records()) {
            $this->recordManualPayment($invoice, $payment);
        }

        return $invoice;
    }

    /**
     * v0.13.5.5 (T4) — tulis SATU baris `payments` LUNAS untuk pembayaran
     * manual. Idempoten (satu baris per invoice): kalau sudah ada baris LUNAS
     * untuk invoice ini, tidak membuat yang kedua. `channel_type` null (bukan
     * gateway); metode nyata di kolom `method`. Tenant-eksplisit + tanpa global
     * scope agar benar baik di konteks ber-Auth (UI) maupun tidak.
     */
    private function recordManualPayment(Invoice $invoice, ManualPaymentInput $payment): void
    {
        $alreadyPaid = Payment::withoutGlobalScopes()
            ->where('tenant_id', $invoice->tenant_id)
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Paid->value)
            ->exists();

        if ($alreadyPaid) {
            return;
        }

        Payment::withoutGlobalScopes()->create([
            'tenant_id' => $invoice->tenant_id,
            'invoice_id' => $invoice->id,
            'xendit_reference_id' => null,
            'channel_type' => null,
            'method' => $payment->method,
            'recorded_by' => $payment->recordedBy,
            'reference_note' => $payment->referenceNote,
            'company_bank_account_id' => $payment->companyBankAccountId,
            'amount' => $invoice->grand_total,
            'status' => PaymentStatus::Paid,
            'paid_at' => $invoice->paid_at ?? now(),
        ]);
    }

    public function markOverdue(Invoice $invoice): Invoice
    {
        return $this->transition($invoice, InvoiceStatus::Overdue);
    }

    /**
     * v0.27.2 (keputusan 4) — membatalkan invoice JUGA melepas
     * subscription_charges yang tertaut (dalam transaksi yang sama): Billed →
     * Pending (invoice_id/billed_at null) agar bisa ditagih ulang di invoice
     * berikutnya; SettledExternally → kosongkan invoice_id (status tetap) agar
     * rinciannya bisa muncul lagi. Tidak ada jalur hard-delete invoice.
     */
    public function cancel(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $cancelled = $this->transition($invoice, InvoiceStatus::Cancelled);

            SubscriptionCharge::where('invoice_id', $invoice->id)
                ->where('status', SubscriptionChargeStatus::Billed->value)
                ->update([
                    'status' => SubscriptionChargeStatus::Pending->value,
                    'invoice_id' => null,
                    'billed_at' => null,
                ]);

            SubscriptionCharge::where('invoice_id', $invoice->id)
                ->where('status', SubscriptionChargeStatus::SettledExternally->value)
                ->update(['invoice_id' => null]);

            return $cancelled;
        });
    }

    private function transition(Invoice $invoice, InvoiceStatus $target): Invoice
    {
        if (! $invoice->status->canTransitionTo($target)) {
            throw new InvalidInvoiceStatusTransitionException($invoice->status, $target);
        }

        $invoice->update(['status' => $target]);

        return $invoice->fresh();
    }

    /**
     * Read-only preview of what generateNextForSubscription() would
     * generate for — used by the scheduled command to check "is this
     * subscription's next due date exactly N days away" without creating
     * anything.
     *
     * @return array{0: Carbon, 1: Carbon, 2: Carbon} [periodStart, periodEnd, dueDate]
     */
    public function previewNextPeriod(Subscription $subscription): array
    {
        return $this->resolvePeriod($subscription);
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon} [periodStart, periodEnd, dueDate]
     */
    private function resolvePeriod(Subscription $subscription): array
    {
        $lastInvoice = $subscription->invoices()->orderByDesc('period_end')->first();

        $periodStart = $lastInvoice !== null
            ? $lastInvoice->period_end->copy()->addDay()
            : $subscription->started_at->copy();

        $dueDate = $this->cycleDateOnOrAfter($periodStart, $subscription->billing_cycle_day);
        $periodEnd = $dueDate->copy();

        return [$periodStart, $periodEnd, $dueDate];
    }

    /**
     * Next date on/after $date whose day-of-month matches $billingCycleDay
     * (clamped to the target month's actual length — e.g. cycle day 31 in
     * February lands on the 28th/29th).
     */
    private function cycleDateOnOrAfter(Carbon $date, int $billingCycleDay): Carbon
    {
        $reference = $date->copy()->startOfDay();
        $day = min($billingCycleDay, $reference->daysInMonth);
        $candidate = $reference->copy()->day($day);

        if ($candidate->lt($reference)) {
            $candidate = $candidate->addMonthNoOverflow();
            $day = min($billingCycleDay, $candidate->daysInMonth);
            $candidate = $candidate->day($day);
        }

        return $candidate;
    }
}
