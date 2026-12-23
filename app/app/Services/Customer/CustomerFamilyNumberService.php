<?php

namespace App\Services\Customer;

use App\Models\Customer;
use App\Models\CustomerFamilyNumber;
use App\Support\WhatsappPhone;
use InvalidArgumentException;

/**
 * v0.29.3 — kelola "Nomor keluarga" pelanggan (maks 3 per pelanggan) + resolusi
 * identitas nomor masuk ke pelanggan (nomor utama ATAU nomor keluarga).
 *
 * Keunikan (identifikasi tetap 1:1): sebuah nomor tidak boleh dipakai sebagai
 * nomor keluarga bila sudah menjadi nomor utama pelanggan lain, atau nomor
 * keluarga pelanggan lain. Semua perbandingan dalam bentuk ternormalisasi 62...
 */
class CustomerFamilyNumberService
{
    public const MAX_PER_CUSTOMER = 3;

    /**
     * Resolusi nomor masuk → pelanggan di tenant ini: cocokkan dulu nomor utama
     * (customers.phone_number), lalu nomor keluarga. null = nomor tak dikenal
     * (→ menu nomor baru). Nomor utama dibandingkan ternormalisasi 62... agar
     * data lama berformat 0xxx tetap cocok.
     */
    public function resolveCustomer(string $phone, int $tenantId): ?Customer
    {
        $normalized = WhatsappPhone::normalize($phone);

        $familyCustomerId = CustomerFamilyNumber::query()
            ->where('tenant_id', $tenantId)
            ->where('phone_number', $normalized)
            ->value('customer_id');

        if ($familyCustomerId !== null) {
            return Customer::withoutGlobalScopes()->find($familyCustomerId);
        }

        // Nomor utama — bandingkan ternormalisasi (kolom bisa 0xxx/62xxx/+62xxx).
        return Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get(['id', 'tenant_id', 'reseller_id', 'name', 'phone_number', 'status'])
            ->first(fn (Customer $c) => WhatsappPhone::normalize((string) $c->phone_number) === $normalized);
    }

    /**
     * @return list<string> nomor keluarga (62...) milik pelanggan ini
     */
    public function list(Customer $customer): array
    {
        return CustomerFamilyNumber::query()
            ->where('customer_id', $customer->id)
            ->orderBy('id')
            ->pluck('phone_number')
            ->all();
    }

    /**
     * Tambah satu nomor keluarga. Melempar InvalidArgumentException (pesan
     * Indonesia) bila: kuota penuh, format tak valid, atau bentrok dengan nomor
     * utama/keluarga mana pun (identifikasi 1:1).
     */
    public function add(Customer $customer, string $phone, ?int $byUserId = null): CustomerFamilyNumber
    {
        $normalized = WhatsappPhone::normalize($phone);

        if (strlen($normalized) < 10 || ! str_starts_with($normalized, '62')) {
            throw new InvalidArgumentException('Nomor tidak valid. Gunakan format nomor HP Indonesia (mis. 0812...).');
        }

        if ($this->countFor($customer) >= self::MAX_PER_CUSTOMER) {
            throw new InvalidArgumentException('Maksimal '.self::MAX_PER_CUSTOMER.' nomor keluarga per pelanggan.');
        }

        $this->assertUnique($normalized, $customer->tenant_id, ignoreCustomerPrimary: $customer);

        return CustomerFamilyNumber::create([
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'phone_number' => $normalized,
            'created_by' => $byUserId,
        ]);
    }

    public function remove(Customer $customer, int $familyNumberId): void
    {
        CustomerFamilyNumber::query()
            ->where('customer_id', $customer->id)
            ->where('id', $familyNumberId)
            ->delete();
    }

    public function countFor(Customer $customer): int
    {
        return CustomerFamilyNumber::query()->where('customer_id', $customer->id)->count();
    }

    /**
     * Seluruh perubahan dari form admin (ganti daftar nomor keluarga sekaligus).
     * $phones = daftar mentah dari form; dinormalisasi + divalidasi + unik.
     * Menyinkronkan: hapus yang tak ada lagi, tambah yang baru.
     *
     * @param  list<string>  $phones
     */
    public function sync(Customer $customer, array $phones, ?int $byUserId = null): void
    {
        $normalized = [];
        foreach ($phones as $raw) {
            $raw = trim((string) $raw);
            if ($raw === '') {
                continue;
            }
            $n = WhatsappPhone::normalize($raw);
            if (strlen($n) < 10 || ! str_starts_with($n, '62')) {
                throw new InvalidArgumentException("Nomor '{$raw}' tidak valid.");
            }
            if (in_array($n, $normalized, true)) {
                throw new InvalidArgumentException("Nomor '{$raw}' terduplikasi.");
            }
            $normalized[] = $n;
        }

        if (count($normalized) > self::MAX_PER_CUSTOMER) {
            throw new InvalidArgumentException('Maksimal '.self::MAX_PER_CUSTOMER.' nomor keluarga per pelanggan.');
        }

        foreach ($normalized as $n) {
            $this->assertUnique($n, $customer->tenant_id, ignoreCustomerPrimary: $customer, ignoreCustomerId: $customer->id);
        }

        $existing = CustomerFamilyNumber::query()->where('customer_id', $customer->id)->get();

        // Hapus yang tidak ada lagi.
        foreach ($existing as $row) {
            if (! in_array($row->phone_number, $normalized, true)) {
                $row->delete();
            }
        }

        // Tambah yang baru.
        $existingNumbers = $existing->pluck('phone_number')->all();
        foreach ($normalized as $n) {
            if (! in_array($n, $existingNumbers, true)) {
                CustomerFamilyNumber::create([
                    'tenant_id' => $customer->tenant_id,
                    'customer_id' => $customer->id,
                    'phone_number' => $n,
                    'created_by' => $byUserId,
                ]);
            }
        }
    }

    /**
     * Bentrok terhadap nomor utama pelanggan lain ATAU nomor keluarga lain?
     * `$ignoreCustomerPrimary` = pelanggan pemilik (nomor keluarga BOLEH sama
     * dengan... tidak — tetap tak boleh sama dengan nomor utama pelanggan ITU
     * sendiri juga, tapi kita izinkan karena tak menimbulkan ambiguitas 1:1;
     * praktiknya dilarang supaya bersih). `$ignoreCustomerId` = abaikan baris
     * nomor keluarga milik pelanggan ini sendiri (untuk sync).
     */
    private function assertUnique(string $normalized, int $tenantId, Customer $ignoreCustomerPrimary, ?int $ignoreCustomerId = null): void
    {
        // Bentrok dengan nomor keluarga lain (unik global di DB; cek eksplisit
        // untuk pesan ramah sebelum insert).
        $familyClash = CustomerFamilyNumber::query()
            ->where('phone_number', $normalized)
            ->when($ignoreCustomerId !== null, fn ($q) => $q->where('customer_id', '!=', $ignoreCustomerId))
            ->exists();
        if ($familyClash) {
            throw new InvalidArgumentException("Nomor {$normalized} sudah terdaftar sebagai nomor keluarga pelanggan lain.");
        }

        // Bentrok dengan nomor utama pelanggan mana pun (tenant ini).
        $primaryClash = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->get(['id', 'phone_number'])
            ->contains(fn (Customer $c) => WhatsappPhone::normalize((string) $c->phone_number) === $normalized);
        if ($primaryClash) {
            throw new InvalidArgumentException("Nomor {$normalized} sudah menjadi nomor utama seorang pelanggan.");
        }
    }
}
