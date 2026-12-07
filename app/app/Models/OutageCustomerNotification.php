<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.4 — jejak satu notifikasi gangguan ke pelanggan (per tahap). Tanpa
 * BelongsToTenant: ditulis dari hook percakapan grup tanpa Auth; tenant
 * diturunkan lewat insiden. decision: sent|simulated|skipped.
 */
class OutageCustomerNotification extends Model
{
    public const STAGE_STARTED = 'started';

    public const STAGE_UPDATED = 'updated';

    public const STAGE_RESOLVED = 'resolved';

    /** v0.10.5 — jejak pertanyaan dua arah ke pelanggan. */
    public const STAGE_INQUIRY = 'inquiry';

    public const STAGE_ACK = 'ack';

    public const STAGE_FOLLOWUP = 'followup';

    public const STAGE_CLOSED = 'closed';

    public const DECISION_SENT = 'sent';

    public const DECISION_SIMULATED = 'simulated';

    public const DECISION_SKIPPED = 'skipped';

    protected $fillable = [
        'incident_id',
        'customer_id',
        'stage',
        'eta_at',
        'decision',
        'reason',
        'is_test',
        'whatsapp_message_log_id',
    ];

    protected function casts(): array
    {
        return [
            'eta_at' => 'datetime',
            'is_test' => 'boolean',
        ];
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(OutageIncident::class, 'incident_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
