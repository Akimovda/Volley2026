<?php

namespace App\Models;

use App\Models\EventOccurrence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Carbon\Carbon;

// Spatie Media Library
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Event extends Model implements HasMedia
{
    use InteractsWithMedia;

    /**
     * Индивидуальная регистрация (без команд на этапе записи): tournament_individual
     * (амплуа + ручное/случайное распределение) и king_beach (свой путь — группы на setup).
     */
    public static function isIndividualRegistrationMode(?string $registrationMode): bool
    {
        return in_array($registrationMode, ['tournament_individual', 'king_beach'], true);
    }

    protected $fillable = [
        'title',
        'description_html',
        'requires_personal_data',
        'classic_level_min',
        'classic_level_max',
        'beach_level_min',
        'beach_level_max',
        'classic_rating_min',
        'classic_rating_max',
        'beach_rating_min',
        'beach_rating_max',
        'minors_policy',
        'notify_unrated_players',
        'trainer_user_id',
        'organizer_id',
        'brand_id',
        'season_id',
        'location_id',
        'timezone',
        'starts_at',
        'duration_sec',
        'is_private',
        'visibility',
        'public_token',
        'direction',
        'format',
        'timeline_color',
        'court_booking_id',
        'allow_registration',
        'registration_mode',
        'tournament_teams_count',
        'tournament_mvp_user_id',

        // registration windows
        'registration_starts_at',
        'subscription_registration_starts_at',
        'registration_ends_at',
        'cancel_self_until',
        'cancel_self_until_waitlist',

        'is_recurring',
        'recurrence_rule',
        'child_age_min',
        'child_age_max',

        'is_paid',
        'price_minor',
        'price_currency',
        'payment_method',
        'cash_payment_tracking_enabled',
        'payment_link',
        'price_text',
        'bot_assistant_enabled',
        'bot_assistant_threshold',
        'bot_assistant_max_fill_pct',
        'is_template',
		'event_photos',

        // Рекламные мероприятия
        'ad_payment_status',
        'ad_payment_method',
        'ad_payment_expires_at',
        'ad_price_rub',
        'ad_yookassa_payment_id',
        'ad_yookassa_payment_url',
        'ad_organizer_notified',
        'ad_organizer_notified',
        'city_notified_at',
    ];

    protected $casts = [
        'requires_personal_data' => 'boolean',
        'is_outdoor' => 'boolean',
        'collect_stats' => 'boolean',
        'stats_rated' => 'boolean',

        'classic_level_min' => 'integer',
        'classic_level_max' => 'integer',
        'beach_level_min' => 'integer',
        'beach_level_max' => 'integer',
        'classic_rating_min' => 'decimal:2',
        'classic_rating_max' => 'decimal:2',
        'beach_rating_min' => 'decimal:2',
        'beach_rating_max' => 'decimal:2',
        'notify_unrated_players' => 'boolean',

        'starts_at' => 'datetime',
        'duration_sec' => 'integer',

        'registration_starts_at' => 'datetime',
        'subscription_registration_starts_at' => 'datetime',
        'registration_ends_at' => 'datetime',
        'cancel_self_until' => 'datetime',
        'cancel_self_until_waitlist' => 'datetime',

        'is_private' => 'boolean',
        'city_notified_at' => 'datetime',
        'allow_registration' => 'boolean',
        'bot_assistant_enabled' => 'boolean',
        'bot_assistant_threshold' => 'integer',
        'bot_assistant_max_fill_pct' => 'integer',
        'is_recurring' => 'boolean',
        'is_paid' => 'boolean',
        'cash_payment_tracking_enabled' => 'boolean',
        'price_minor' => 'integer',
        'price_currency' => 'string',
        'child_age_min' => 'integer',
        'child_age_max' => 'integer',
        'is_template' => 'boolean',
		'event_photos' => 'array',
    ];

    /* ===================== Media ===================== */

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('tournament_photos')
            ->registerMediaConversions(function (\Spatie\MediaLibrary\MediaCollections\Models\Media $media) {
                $this->addMediaConversion('thumb')
                    ->width(400)->height(300)->sharpen(5);
            });

        $this->addMediaCollection('cover')->singleFile();
    }

    /* ===================== Relations ===================== */

    public function roleSlots(): HasMany
    {
        return $this->hasMany(\App\Models\EventRoleSlot::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(EventOccurrence::class);
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_registrations')
            ->withTimestamps();
    }
    
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id')
            ->withTrashed();
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Brand::class);
    }

    public function courtBooking(): BelongsTo
    {
        return $this->belongsTo(CourtBooking::class);
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(TournamentSeason::class, 'season_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_id');
    }
    public function tournamentSetting()
    {
        return $this->hasOne(EventTournamentSetting::class);
    }
    /**
     * Классика без амплуа (игра 4x2): запись одним общим списком, слот 'player', как в пляжке.
     * Флаг хранится в event_game_settings.registration_without_positions.
     */
    /**
     * Пляжка 2×2 в режиме «По амплуа» (Блокирующий + Защитник). Флаг — event_game_settings.registration_by_roles
     * (как registration_without_positions у классики); позиции ['blocker','defender'] пишутся в positions для механизма слотов.
     */
    public function registersByBeachRoles(): bool
    {
        if (($this->direction ?? null) !== 'beach') {
            return false;
        }
        return (bool) ($this->gameSettings?->registration_by_roles ?? false);
    }

    /**
     * Направление с точки зрения РЕГИСТРАЦИИ ПО ПОЗИЦИЯМ: 'classic', если у события есть выбор позиции (классика ИЛИ пляжка «По амплуа»),
     * иначе 'beach'. Одна точка вместо `direction === 'classic'` в проверках записи, листе ожидания и формах.
     */
    public function registrationDirection(): string
    {
        $d = (string) ($this->direction ?? 'classic');

        return ($d === 'beach' && $this->registersByBeachRoles()) ? 'classic' : $d;
    }

    public function registersWithoutPositions(): bool
    {
        return (bool) ($this->gameSettings?->registration_without_positions ?? false);
    }

    public function gameSettings(): HasOne
    {
        return $this->hasOne(
            EventGameSetting::class,
            'event_id',
            'id'
        );
    }
    public function notificationChannels()
    {
        return $this->hasMany(\App\Models\EventNotificationChannel::class);
    }
    /* ===================== Treners ===================== */
            public function trainers()
        {
            return $this->belongsToMany(
                \App\Models\User::class,
                'event_trainers',
                'event_id',
                'user_id'
            );
        }

    /* ===================== Computed times ===================== */

    /**
     * ends_at_utc = starts_at + duration_sec
     */
    public function getEndsAtUtcAttribute(): ?Carbon
    {
        if (!$this->starts_at || !$this->duration_sec) {
            return null;
        }

        return Carbon::parse($this->starts_at, 'UTC')
            ->addSeconds((int)$this->duration_sec);
    }

    /**
     * ends_at_local — для отображения
     */
    public function getEndsAtLocalAttribute(): ?Carbon
    {
        $endsUtc = $this->ends_at_utc;

        if (!$endsUtc) {
            return null;
        }

        $tz = $this->timezone ?: 'UTC';

        return $endsUtc->setTimezone($tz);
    }


    /* ── Tournament ── */

    public function tournamentStages(): HasMany
    {
        return $this->hasMany(TournamentStage::class)->orderBy('sort_order');
    }

    public function tournamentMatches(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(TournamentMatch::class, TournamentStage::class, 'event_id', 'stage_id');
    }

    public function playerTournamentStats(): HasMany
    {
        return $this->hasMany(PlayerTournamentStats::class);
    }


    public function seasonEvent(): ?\Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(\App\Models\TournamentSeasonEvent::class);
    }

}
