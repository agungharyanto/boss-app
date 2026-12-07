<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * v0.10.5 — percakapan dua arah dengan satu pelanggan terdampak gangguan.
 * Tanpa BelongsToTenant: ditulis/dibaca dari command & webhook tanpa Auth;
 * tenant_id eksplisit.
 */
class OutageCustomerConversation extends Model
{
    public const STATE_ASKED = 'asked';

    public const STATE_AWAITING_FOLLOWUP = 'awaiting_followup';

    public const STATE_ANSWERED_WAITING = 'answered_waiting';

    public const STATE_CLOSED = 'closed';

    public const STATE_EXPIRED = 'expired';

    public const ANSWER_POWER = 'power';

    public const ANSWER_INTENTIONAL = 'intentional';

    public const ANSWER_NONE = 'none';

    public const ANSWER_UNKNOWN = 'unknown';

    /** State yang masih menerima balasan masuk dari pelanggan. */
    public const OPEN_FOR_REPLY = [
        self::STATE_ASKED,
        self::STATE_AWAITING_FOLLOWUP,
        self::STATE_ANSWERED_WAITING,
    ];

    /** State yang masih layak diberi pesan "sudah normal kembali" saat pulih. */
    public const OPEN_FOR_RECOVERY = [
        self::STATE_ASKED,
        self::STATE_AWAITING_FOLLOWUP,
        self::STATE_ANSWERED_WAITING,
        self::STATE_EXPIRED,
    ];

    protected $fillable = [
        'tenant_id',
        'incident_id',
        'customer_id',
        'recipient_phone',
        'is_test',
        'state',
        'answer',
        'answer_signature',
        'eta_at',
        'asked_at',
        'last_inbound_at',
        'followup_sent_at',
        'help_sent_count',
        'ticket_triggered',
        'closed_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_test' => 'boolean',
            'eta_at' => 'datetime',
            'asked_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'followup_sent_at' => 'datetime',
            'help_sent_count' => 'integer',
            'ticket_triggered' => 'boolean',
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
