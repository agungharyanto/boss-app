<?php

namespace App\Models;

use App\Enums\OutageGroupState;
use App\Enums\OutageScopeType;
use App\Enums\OutageStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * v0.10.1 Outage Engine — insiden gangguan. code unik per tenant (G0001).
 */
class OutageIncident extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'scope_type',
        'scope_key',
        'scope_label',
        'location_odp_ids',
        'status',
        'verified',
        'held',
        'affected_count',
        'opened_at',
        'resolved_at',
        'cause',
        'eta_at',
        'group_state',
        'group_asked_at',
        'group_message_id',
        'group_poll_id',
        'group_answered_by',
        'group_votes',
        'customer_notified_at',
        'reminder_sent_at',
        'group_messages_sent',
        'ticket_status',
        'ticket_opened_at',
        'ticket_assigned_user_id',
        'ticket_assigned_label',
        'ticket_closed_at',
        // v0.10.7 — threading tiket.
        'ticket_message_id',
        'ticket_message_log_id',
        'ticket_assignees',
        'ticket_digest_id',
    ];

    protected function casts(): array
    {
        return [
            'scope_type' => OutageScopeType::class,
            'status' => OutageStatus::class,
            'verified' => 'boolean',
            'held' => 'boolean',
            'location_odp_ids' => 'array',
            'affected_count' => 'integer',
            'opened_at' => 'datetime',
            'resolved_at' => 'datetime',
            'eta_at' => 'datetime',
            'group_state' => OutageGroupState::class,
            'group_asked_at' => 'datetime',
            'group_answered_by' => 'array',
            'group_votes' => 'array',
            'customer_notified_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'group_messages_sent' => 'integer',
            'ticket_opened_at' => 'datetime',
            'ticket_closed_at' => 'datetime',
            'ticket_assignees' => 'array',
        ];
    }

    /** v0.10.5 — ticket_status: null|open|in_progress|done. */
    public const TICKET_OPEN = 'open';

    public const TICKET_IN_PROGRESS = 'in_progress';

    public const TICKET_DONE = 'done';

    /** v0.10.5 (ralat) — tiket ditutup karena pelanggan meralat jawaban. */
    public const TICKET_CANCELLED = 'cancelled';

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ticket_assigned_user_id');
    }

    // v0.10.7 — ringkasan tiket massal (K4) yang jadi induk reply.
    public function ticketDigest(): BelongsTo
    {
        return $this->belongsTo(OutageTicketDigest::class, 'ticket_digest_id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(OutageCustomerConversation::class, 'incident_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(OutageIncidentCustomer::class, 'incident_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OutageIncidentEvent::class, 'incident_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
