<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.1 Outage Engine — timeline gaya percakapan. `kind` disimpan string
 * (lihat App\Enums\OutageEventKind untuk label); meta json bebas.
 */
class OutageIncidentEvent extends Model
{
    protected $fillable = [
        'incident_id',
        'occurred_at',
        'actor_type',
        'actor_user_id',
        'kind',
        'body',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(OutageIncident::class, 'incident_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
