<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Одобрение подростка (младше 18) организатором для ВЗРОСЛЫХ мероприятий (events.minors_policy='approval').
 * Одно на пару (организатор, игрок); действует на все взрослые мероприятия этого организатора.
 * status: pending | approved | rejected | revoked.
 */
class OrganizerMinorApproval extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const REVOKED = 'revoked';

    protected $table = 'organizer_minor_approvals';

    protected $fillable = [
        'organizer_id', 'user_id', 'status', 'requested_event_id', 'requested_direction',
        'decided_by', 'decided_at', 'last_notified_at',
    ];

    protected $casts = [
        'decided_at' => 'datetime',
        'last_notified_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function requestedEvent(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'requested_event_id');
    }
}
