<?php
	
	namespace App\Models;
	
	use Carbon\Carbon;
	use App\Services\ProfileUpdateGuard;
	use Illuminate\Database\Eloquent\Factories\HasFactory;
	use Illuminate\Database\Eloquent\Relations\BelongsTo;
	use Illuminate\Database\Eloquent\Relations\HasMany;
	use Illuminate\Database\Eloquent\SoftDeletes;
	use Illuminate\Foundation\Auth\User as Authenticatable;
	use Illuminate\Notifications\Notifiable;
	use Illuminate\Support\Facades\Storage;
	use Laravel\Fortify\TwoFactorAuthenticatable;
	use Laravel\Jetstream\HasProfilePhoto;
	use Laravel\Sanctum\HasApiTokens;
	use App\Traits\HasPremium;
	
	// Spatie Media Library
	use Spatie\Image\Enums\Fit;
	use Spatie\MediaLibrary\HasMedia;
	use Spatie\MediaLibrary\InteractsWithMedia;
	use Spatie\MediaLibrary\MediaCollections\Models\Media;
	
	class User extends Authenticatable implements HasMedia
	{
		use HasApiTokens;
		use HasFactory;
		use HasProfilePhoto;
		use Notifiable;
		use TwoFactorAuthenticatable;
		use SoftDeletes;
		use InteractsWithMedia;
		use HasPremium;
		
		// --------------------------------------------------
		// Mass assignment
		// --------------------------------------------------
		
		protected $fillable = [
        'first_name',
        'name',
        'email',
        'last_name',
        'patronymic',
        'phone',
        'birth_date',
        'city_id',
        'country_code',
        'timezone',
        'gender',
        'height_cm',
        'beach_universal',
        'allow_user_contact',
        'notify_player_registrations',
        'registration_notify_channel_id',
        'registration_notify_also_dm',
        'registration_notify_thread_id',
        'max_user_id',
        'notify_new_events_in_city',
        'accept_invites',
        'geo_sharing',
        'avatar_media_id',
        'profile_completed_at',
        'biometric_token',
        'google_id',
        'locale',
        'is_club_manager',
        'club_report_monthly',
		];
		
		/**
		 * users.locale имеет DB-default 'ru' — без этого новый пользователь из EN-браузера/приложения
		 * получал бы 'ru' и автодетект языка (SetLocale) для него никогда бы не работал.
		 * Берём язык, который в этом запросе реально показывался (сессия/Accept-Language).
		 */
		protected static function booted(): void
		{
			static::creating(function (self $user) {
				if (empty($user->locale)) {
					$user->locale = app()->getLocale();
				}
			});
		}

		protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
        'biometric_token',
		];
		
		
		protected $casts = [
        'payload' => 'array',
        'read_at' => 'datetime',
        'avatar_media_id' => 'integer',  // 👈 ДОБАВИТЬ
        'is_club_manager' => 'boolean',
        'club_report_monthly' => 'boolean',
		];
		
		protected function casts(): array
		{
			return [
            'birth_date'                  => 'date',
            'profile_completed_at'        => 'datetime',
            'phone_verified_at'           => 'datetime',
            'beach_universal'             => 'boolean',
            'allow_user_contact'          => 'boolean',
            'notify_player_registrations' => 'boolean',
            'registration_notify_also_dm' => 'boolean',
            'notify_new_events_in_city'   => 'boolean',
            'is_hidden'                   => 'boolean',
            'events_filters'              => 'array',
            'is_test'                     => 'boolean',
            'is_placeholder'              => 'boolean',
            'max_notifications_enabled'      => 'boolean',
            'accept_invites'                 => 'boolean',
            'geo_sharing'                    => 'boolean',
            'max_notify_linked_at'           => 'datetime',
            'notify_card_hidden_until'       => 'datetime',
            'notify_line_shown_at'           => 'datetime',
            'telegram_notifications_enabled' => 'boolean',
            'vk_notifications_enabled'       => 'boolean',
            'password'                    => 'hashed',
			];
		}
		
		/** Пустышка, которой может управлять $actor (создатель или админ). */
		public function isPlaceholderManagedBy(User $actor): bool
		{
			if (!$this->is_placeholder || $this->deleted_at !== null || $this->merged_into_user_id !== null) {
				return false;
			}
			if ($actor->isAdmin()) {
				return true;
			}
			return $actor->isOrganizer() && (int) $this->created_by_user_id === (int) $actor->id;
		}

		public function notificationsInbox()
		{
			return $this->hasMany(\App\Models\UserNotification::class, 'user_id');
		}

		public function deviceTokens(): HasMany
		{
			return $this->hasMany(DeviceToken::class);
		}
		// --------------------------------------------------
		// Media Library
		// --------------------------------------------------
		
		public function registerMediaCollections(): void
		{
			// Коллекция photos - храним оригиналы (как было)
			$this->addMediaCollection('photos')
			->useDisk('public');
			
			// НОВАЯ коллекция для фото мероприятий
			$this->addMediaCollection('event_photos')
			->useDisk('public');
			
			// Коллекция avatar - как было
			$this->addMediaCollection('avatar')
			->singleFile()
			->useDisk('public');
		// Логотип школы (1:1)
		$this->addMediaCollection('school_logo')
		->useDisk('public');

		// Обложка школы (16:9)
		$this->addMediaCollection('school_cover')
		->useDisk('public');

		// Турнирный альбом организатора (16:9)
		$this->addMediaCollection('tournament_photos')
		->useDisk('public');
		}
		
		public function registerMediaConversions(Media $media = null): void
		{
			
			// THUMB — как было, для коллекции photos
			$this->addMediaConversion('thumb')
			->format($media && $media->mime_type === 'image/webp' ? 'webp' : 'jpg')
			->fit(Fit::Crop, 360, 360)
			->nonQueued()
			->performOnCollections('photos');
			
			// НОВАЯ конверсия для фото мероприятий
			$this->addMediaConversion('event_thumb')
			->format($media && $media->mime_type === 'image/webp' ? 'webp' : 'jpg')
			->fit(Fit::Crop, 640, 360)  // 👈 было '>fit', исправил на '->fit'
			->nonQueued()
			->performOnCollections('event_photos');

			// Логотип школы (1:1)
			$this->addMediaConversion('school_logo_thumb')
			->format($media && $media->mime_type === 'image/webp' ? 'webp' : 'jpg')
			->fit(Fit::Crop, 360, 360)
			->nonQueued()
			->performOnCollections('school_logo');

			// Обложка школы (16:9)
			$this->addMediaConversion('school_cover_thumb')
			->format($media && $media->mime_type === 'image/webp' ? 'webp' : 'jpg')
			->fit(Fit::Crop, 640, 360)
			->nonQueued()
			->performOnCollections('school_cover');

			// Турнирный альбом организатора (16:9)
			$this->addMediaConversion('tournament_thumb')
			->format($media && $media->mime_type === 'image/webp' ? 'webp' : 'jpg')
			->fit(Fit::Crop, 640, 360)
			->nonQueued()
			->performOnCollections('tournament_photos');

		}
		
		// --------------------------------------------------
		// Avatar URL (Jetstream compatible)
		// --------------------------------------------------
		
		// app/Models/User.php
		
		public function getProfilePhotoUrlAttribute(): string
		{
			// 1. Аватар из галереи (через avatar_media_id)
			if ($this->avatar_media_id) {
				// Ищем медиа по ID в коллекции photos
				$media = $this->getMedia('photos')->firstWhere('id', $this->avatar_media_id);
				if ($media && $media->hasGeneratedConversion('thumb')) {
					return $media->getUrl('thumb');
				}
			}
			
			
			
			// 4. Дефолтный
			return $this->defaultProfilePhotoUrl();
		}
		
		protected function defaultProfilePhotoUrl(): string
		{
			$initials = collect(explode(' ', $this->name ?? 'User'))
            ->map(fn ($s) => mb_substr($s, 0, 1))
            ->join(' ');
			
			return 'https://ui-avatars.com/api/?name='
            . urlencode($initials)
            . '&color=7F9CF5&background=EBF4FF';
		}
		
		// --------------------------------------------------
		// Relations
		// --------------------------------------------------
		
		public function city(): BelongsTo
		{
			return $this->belongsTo(City::class);
		}

		public function brand(): BelongsTo
		{
			return $this->belongsTo(\App\Models\Brand::class);
		}
		
		public function classicPositions(): HasMany
		{
			return $this->hasMany(UserClassicPosition::class);
		}
		
		public function beachZones(): HasMany
		{
			return $this->hasMany(UserBeachZone::class);
		}

		public function ownedLocations(): HasMany
		{
			return $this->hasMany(Location::class, 'owner_id');
		}

		public function courtBookings(): HasMany
		{
			return $this->hasMany(\App\Models\CourtBooking::class);
		}

		// --------------------------------------------------
		// Roles
		// --------------------------------------------------
		
		public function isProfileComplete(): bool
		{
			return !empty($this->first_name)
				&& !empty($this->last_name)
				&& !empty($this->phone);
		}

		public function getMissingFieldsForEvent(\App\Models\Event $event, ?\App\Models\EventOccurrence $occurrence = null): array
		{
			$missing = [];

			// 1. Возрастное ограничение → нужна дата рождения
			$agePolicy = ($occurrence?->age_policy) ?? $event->age_policy ?? 'any';
			if ($agePolicy !== 'any' && empty($this->birth_date)) {
				$missing[] = 'birth_date';
			}

			$direction = (string) ($event->direction ?? 'classic');

			// 2. Ограничение по уровню классики → нужен classic_level
			if ($direction === 'classic') {
				[$lvMin, $lvMax] = \App\Services\RatingRangeService::bounds($occurrence, $event, 'classic');
				if ((!is_null($lvMin) || !is_null($lvMax)) && is_null($this->classic_level)) {
					$missing[] = 'classic_level';
				}
			}

			// 3. Ограничение по уровню пляжки → нужен beach_level
			if ($direction === 'beach') {
				[$lvMin, $lvMax] = \App\Services\RatingRangeService::bounds($occurrence, $event, 'beach');
				if ((!is_null($lvMin) || !is_null($lvMax)) && is_null($this->beach_level)) {
					$missing[] = 'beach_level';
				}
			}

			// 4. Гендерная политика → нужен пол
			$gameSettings = $event->gameSettings;
			$genderPolicy = $gameSettings?->gender_policy ?? 'mixed_open';
			if ($genderPolicy !== 'mixed_open' && empty($this->gender)) {
				$missing[] = 'gender';
			}

			// 5. Требование персональных данных → все личные поля
			$requiresPersonalData = ($occurrence !== null && !is_null($occurrence->requires_personal_data))
				? (bool) $occurrence->requires_personal_data
				: (bool) ($event->requires_personal_data ?? false);

			if ($requiresPersonalData) {
				if (empty($this->first_name) || empty($this->last_name)) {
					$missing[] = 'full_name';
				}
				if (empty($this->patronymic)) {
					$missing[] = 'patronymic';
				}
				if (empty($this->phone)) {
					$missing[] = 'phone';
				}
				if (empty($this->gender) && !in_array('gender', $missing, true)) {
					$missing[] = 'gender';
				}
				if (empty($this->birth_date) && !in_array('birth_date', $missing, true)) {
					$missing[] = 'birth_date';
				}
			}

			return array_values(array_unique($missing));
		}

		public function isAdmin(): bool
		{
			return ProfileUpdateGuard::isAdmin($this);
		}

		public function hasHealthConsent(): bool
		{
			$version = config('activity.consent_version');
			return UserConsent::where('user_id', $this->id)
				->where('type', 'health_activity')
				->where('document_version', $version)
				->exists();
		}
		
		public function isOrganizer(): bool
		{
			return ProfileUpdateGuard::isOrganizer($this);
		}
		
		public function isStaff(): bool
		{
			return ProfileUpdateGuard::isStaff($this);
		}

		public function staffAssignment(): \Illuminate\Database\Eloquent\Relations\HasOne
		{
			return $this->hasOne(\App\Models\StaffAssignment::class, 'staff_user_id');
		}

		public function getOrganizerIdForStaff(): ?int
		{
			if ($this->isStaff()) {
				return $this->staffAssignment?->organizer_id;
			}
			return ($this->isOrganizer() || $this->isAdmin()) ? $this->id : null;
		}

		public function staffMembers(): \Illuminate\Database\Eloquent\Relations\HasMany
		{
			return $this->hasMany(\App\Models\StaffAssignment::class, 'organizer_id');
		}

		// --------------------------------------------------
		// Helpers
		// --------------------------------------------------
		
public function getNameAttribute($value): string
{
    // Приоритет: first_name + last_name
    $first = trim((string) $this->first_name);
    $last  = trim((string) $this->last_name);
    if ($first !== '' || $last !== '') {
        return trim($first . ' ' . $last);
    }
    // Фолбэк: сырое поле name (если задано и не плейсхолдер)
    if (!empty($value) && $value !== 'Пользователь') {
        return $value;
    }
    return 'Игрок_#' . $this->id;
}



		public function displayName(): string
		{
			return $this->name;
		}
		
		public function ageYears(): ?int
		{
			return $this->birth_date
            ? Carbon::parse($this->birth_date)->age
            : null;
		}
		
		public function captainedEventTeams()
		{
			return $this->hasMany(\App\Models\EventTeam::class, 'captain_user_id');
		}
		
		public function eventTeamMembers()
		{
			return $this->hasMany(\App\Models\EventTeamMember::class);
		}
		
		public function submittedEventTeamApplications()
		{
			return $this->hasMany(\App\Models\EventTeamApplication::class, 'submitted_by_user_id');
		}
		
		public function reviewedEventTeamApplications()
		{
			return $this->hasMany(\App\Models\EventTeamApplication::class, 'reviewed_by_user_id');
		}
		
		// ──────────────────────────────────────────────────────
    // Premium
    // ──────────────────────────────────────────────────────

    public function activePremium(): ?\App\Models\PremiumSubscription
    {
        return \App\Models\PremiumSubscription::where('user_id', $this->id)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->latest('expires_at')
            ->first();
    }

    public function isPremium(): bool
    {
        return \App\Models\PremiumSubscription::where('user_id', $this->id)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->exists();
    }

    // ──────────────────────────────────────────────────────
    // Друзья (для всех)
    // ──────────────────────────────────────────────────────

    public function friends()
    {
        return $this->belongsToMany(
            User::class, 'friendships', 'user_id', 'friend_id'
        );
    }

    public function isFriendWith(int $userId): bool
    {
        return \App\Models\Friendship::where('user_id', $this->id)
            ->where('friend_id', $userId)
            ->exists();
    }

    // ──────────────────────────────────────────────────────
    // Гости профиля (просмотр — только Premium)
    // ──────────────────────────────────────────────────────

    /** Записать визит (всегда, в фоне) */
    public function recordVisit(int $visitorUserId): void
    {
        if ($visitorUserId === $this->id) return;

        \App\Models\ProfileVisit::updateOrCreate(
            ['profile_user_id' => $this->id, 'visitor_user_id' => $visitorUserId],
            ['visited_at' => now()]
        );
    }

    /** Получить гостей за N дней (только для Premium) */
    public function recentVisitors(int $days = 7)
    {
        return \App\Models\ProfileVisit::where('profile_user_id', $this->id)
            ->where('visited_at', '>=', now()->subDays($days))
            ->orderByDesc('visited_at')
            ->with('visitor')
            ->get()
            ->unique('visitor_user_id');
    }

    // ──────────────────────────────────────────────────────
    // Organizer Pro
    // ──────────────────────────────────────────────────────

    public function isOrganizerPro(): bool
    {
        return \App\Models\OrganizerSubscription::where('user_id', $this->id)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->exists();
    }

    public function getFormattedPhoneAttribute(): string
		{
			if (!$this->phone) return '';

			// Зарубежные номера (E.164 не с +7) — международный формат через libphonenumber
			if (str_starts_with($this->phone, '+') && !str_starts_with($this->phone, '+7')) {
				try {
					$util = \libphonenumber\PhoneNumberUtil::getInstance();
					return $util->format($util->parse($this->phone, null), \libphonenumber\PhoneNumberFormat::INTERNATIONAL);
				} catch (\Throwable $e) {
					return $this->phone;
				}
			}
			
			$phone = preg_replace('/[^0-9]/', '', $this->phone);
			
			if (strlen($phone) === 11) {
				return '+' . substr($phone, 0, 1) . ' (' . substr($phone, 1, 3) . ') ' . 
				substr($phone, 4, 3) . '-' . substr($phone, 7, 2) . '-' . substr($phone, 9, 2);
			}
			
			if (strlen($phone) === 10) {
				return '+7 (' . substr($phone, 0, 3) . ') ' . 
				substr($phone, 3, 3) . '-' . substr($phone, 6, 2) . '-' . substr($phone, 8, 2);
			}
			
			return $this->phone;
		}	
		
	
    /* ── Tournament stats ── */

    public function tournamentStats(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PlayerTournamentStats::class);
    }

    public function careerStats(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PlayerCareerStats::class);
    }

    public function careerStatsClassic(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PlayerCareerStats::class)->where('direction', 'classic');
    }

    public function careerStatsBeach(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(PlayerCareerStats::class)->where('direction', 'beach');
    }


    public function tournamentSeasons(): HasMany
    {
        return $this->hasMany(\App\Models\TournamentSeason::class, 'organizer_id');
    }

    public function tournamentSeasonStats(): HasMany
    {
        return $this->hasMany(\App\Models\TournamentSeasonStats::class);
    }

    public function athleteProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(AthleteProfile::class);
    }

    public function athleteDevices(): HasMany
    {
        return $this->hasMany(AthleteDevice::class);
    }

    public function activitySessions(): HasMany
    {
        return $this->hasMany(ActivitySession::class);
    }

    // ──────────────────────────────────────────────────────
    // Тренерский модуль
    // ──────────────────────────────────────────────────────

    public function trainerProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrainerProfile::class);
    }

    public function isTrainer(): bool
    {
        return $this->trainerProfile()->exists();
    }

    public function schoolMemberships(): HasMany
    {
        return $this->hasMany(SchoolTrainer::class, 'user_id');
    }

}
