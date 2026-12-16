<?php

namespace App\Models;

use App\Enums\WhatsappEventType;
use App\Enums\WhatsappMessageStatus;
use App\Models\Concerns\BelongsToResellerScope;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\WhatsappMessageLogFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.26.4 — `phone_number` DIPAKAI ULANG untuk menyimpan JID GRUP mentah
 * (bentuk "xxxxxxxxxx-xxxxxxxxxx@g.us") untuk baris yang dibuat lewat
 * `WhatsappGatewayService::buildAndQueueForGroup()` — Opsi A, dikonfirmasi
 * eksplisit Agung (bukan kolom baru `group_jid`, demi menghindari migration).
 * Nilainya TIDAK PERNAH lewat `WhatsappPhone::normalize()` untuk baris jenis
 * ini (fungsi itu khusus nomor telepon individu, akan merusak string JID
 * grup kalau dipaksakan). Cara membedakan baris individu vs grup: baris
 * grup selalu dikirim lewat `SendWhatsappGroupMessageJob` (bukan
 * `SendWhatsappMessageJob`) — tidak ada flag/kolom terpisah untuk ini,
 * kelas Job-nya sendiri yang jadi penanda.
 */
class WhatsappMessageLog extends Model
{
    /** @use HasFactory<WhatsappMessageLogFactory> */
    use BelongsToResellerScope, BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'reseller_id',
        'customer_id',
        'invoice_id',
        'phone_number',
        'event_type',
        'template_id',
        // v0.13.5.3 — pelaku kirim MANUAL (admin); null = otomatis/sistem.
        'sent_by_user_id',
        'rendered_content',
        // v0.10.7 — threading pesan grup (reply/mention).
        'gateway_message_id',
        'quoted_message_id',
        'quoted_participant',
        'quoted_text',
        'mentions',
        'attachment',
        'status',
        // v0.13.5.3 — baris hasil "Mode Uji" (dikirim ke nomor uji, bukan
        // pelanggan). Penanda "terkirim ke pelanggan" hanya hitung non-uji.
        'is_test',
        'failed_reason',
        'attempts',
        'queued_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'event_type' => WhatsappEventType::class,
            'status' => WhatsappMessageStatus::class,
            'attachment' => 'array',
            'mentions' => 'array',
            'is_test' => 'boolean',
            'queued_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Batasi ke baris yang `event_type`-nya masih dikenal
     * `App\Enums\WhatsappEventType` yang sedang berjalan.
     *
     * Alasan: `event_type` di-cast ke enum backed value — sebuah baris log
     * dengan `event_type` yang TIDAK dikenal kode yang berjalan (case enum
     * dihapus/di-rename, atau — kasus nyata yang memicu ini — baris di-seed
     * oleh branch fitur yang lebih baru & belum di-merge, lalu working tree
     * balik ke branch lama) akan melempar `ValueError` saat hidrasi Eloquent
     * dan meng-500-kan seluruh halaman antrian. Setiap listing antrian
     * (Livewire `WhatsappGatewayIndex` + REST `WhatsappMessageLogController`)
     * memakai scope ini supaya baris "asing" cuma tersembunyi, bukan
     * merusak halaman — dan otomatis muncul lagi begitu kode menyusul.
     */
    public function scopeKnownEventType(Builder $query): Builder
    {
        return $query->whereIn('event_type', array_column(WhatsappEventType::cases(), 'value'));
    }

    /**
     * v0.28.4 (SEBAR-BATCH) — baris yang masih "berlaku" untuk hitung plafon &
     * dedup: SEMUA status KECUALI Cancelled. Satu sumber kebenaran (A2) dipakai
     * CustomerAutoSendGate::queuedToday(), CustomerAutoSendOrchestrator
     * (reminderAlreadyHandledToday / invoiceAlreadySentNonTest), dan ketiga
     * command lama. Failed TETAP dihitung (perilaku T2 — upaya kirim yang gagal
     * tetap mengonsumsi plafon). Cancelled = sengaja tak dikirim (D5) → tak
     * dihitung, sehingga kandidatnya di-collect ulang orkestrator.
     */
    public function scopeEffective(Builder $query): Builder
    {
        return $query->where('status', '!=', WhatsappMessageStatus::Cancelled->value);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessageTemplate::class, 'template_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }
}
