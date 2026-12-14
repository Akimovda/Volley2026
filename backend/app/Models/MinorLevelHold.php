<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Запись подростка «на подтверждении организатора» (см. миграцию minor_level_holds и MinorLevelHoldService). */
class MinorLevelHold extends Model
{
    public const HELD = 'held';
    public const ALLOWED = 'allowed';
    public const AUTO = 'auto';
    public const REJECTED = 'rejected';
    public const WITHDRAWN = 'withdrawn';

    protected $table = 'minor_level_holds';

    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime',
        'decided_at' => 'datetime',
        'remind24_at' => 'datetime',
        'remind3_at' => 'datetime',
        'review_asked_at' => 'datetime',
        'review_reminded_at' => 'datetime',
        'review_done_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'event_id');
    }

    public function occurrence(): BelongsTo
    {
        return $this->belongsTo(EventOccurrence::class, 'occurrence_id');
    }

    public function isHeld(): bool
    {
        return $this->status === self::HELD;
    }
}
