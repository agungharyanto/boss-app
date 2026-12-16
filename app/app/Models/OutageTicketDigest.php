<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v0.10.7 — SATU pesan ringkasan tiket massal (K4): saat > threshold tiket
 * baru dibuat dalam window, pesan individual ditahan dan diganti satu pesan
 * ringkasan yang menjadi INDUK reply tiket-tiket itu. Tidak tenant-scoped
 * otomatis (dipakai dari command tanpa Auth); query selalu tenant_id eksplisit.
 */
class OutageTicketDigest extends Model
{
    protected $fillable = ['tenant_id', 'message_log_id', 'group_message_id', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(OutageIncident::class, 'ticket_digest_id');
    }
}
