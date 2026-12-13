<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Окно «Пригласить игроков»: кандидаты (площадки, где играли, в радиусе от площадки игры; город площадки; поиск по имени),
 * фильтры допуска, лимиты приглашений. Точек игроков не раскрываем: подпись — «играет на этой площадке» / «~N км» / город.
 */
class InviteCandidatesService
{
    public const DEFAULT_RADIUS = 15;
    public const MAX_RADIUS = 50;
    public const LIST_LIMIT = 30;

    public const LIMIT_GAME = 10;       // участник: приглашений на игру
    public const LIMIT_DAY = 30;        // участник: в сутки
    public const LIMIT_GAME_MGR = 50;   // организатор/тренер
    public const LIMIT_DAY_MGR = 100;
    public const LIMIT_RECIPIENT_DAY = 3;

    /** Организатор мероприятия или тренер — расширенные лимиты и право приглашать без записи. */
    public static function isManager(User $user, Event $event): bool
    {
        if ((int) $event->organizer_id === (int) $user->id) {
            return true;
        }

        if (DB::table('event_trainers')->where('event_id', $event->id)->where('user_id', $user->id)->exists()) {
            return true;
        }

        // стафф организатора мероприятия (organizer_staff)
        return DB::table('organizer_staff')->where('organizer_id', (int) $event->organizer_id)->where('staff_user_id', (int) $user->id)->exists();
    }

    public static function isRegistered(User $user, EventOccurrence $occ): bool
    {
        return DB::table('event_registrations')->where('occurrence_id', $occ->id)->where('user_id', $user->id)
            ->whereNull('cancelled_at')->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'confirmed'))->exists();
    }

    public static function canInvite(User $user, Event $event, EventOccurrence $occ): bool
    {
        return self::isManager($user, $event) || self::isRegistered($user, $occ);
    }

    /** Округление расстояния для показа: до 2 → 2; до 5 шаг 1; дальше шаг 5 до 50. */
    public static function roundKm(float $km): int
    {
        if ($km <= 2) {
            return 2;
        }
        if ($km <= 5) {
            return (int) ceil($km);
        }

        return (int) min(self::MAX_RADIUS, ceil($km / 5) * 5);
    }

    /** Остаток лимитов приглашающего: ['game' => n, 'day' => n]. */
    public function limitsLeft(User $inviter, Event $event, EventOccurrence $occ): array
    {
        $mgr = self::isManager($inviter, $event);
        $usedGame = DB::table('event_invites')->where('from_user_id', $inviter->id)->where('occurrence_id', $occ->id)->count();
        $usedDay = DB::table('event_invites')->where('from_user_id', $inviter->id)->where('sent_at', '>', now()->subDay())->count();

        return [
            'game' => max(0, ($mgr ? self::LIMIT_GAME_MGR : self::LIMIT_GAME) - $usedGame),
            'day' => max(0, ($mgr ? self::LIMIT_DAY_MGR : self::LIMIT_DAY) - $usedDay),
        ];
    }

    /**
     * @param int[]|null $onlyIds проверка конкретных игроков (при отправке): тот же отбор, но без лимита списка
     * @param array $opts city: ?int — фильтр «Город» (по умолчанию город площадки; null — без города), geo_only: bool — «Только по геопозиции"
     * @return Collection<int, array> элементы: user, source (area|city|search), km, same_venue, city_name, has_channel
     */
    public function candidates(Event $event, EventOccurrence $occ, User $inviter, int $radiusKm = self::DEFAULT_RADIUS, string $q = '', ?array $onlyIds = null, array $opts = []): Collection
    {
        $radiusKm = max(1, min(self::MAX_RADIUS, $radiusKm));
        $loc = $event->location;
        $lat = $loc?->lat !== null ? (float) $loc->lat : null;
        $lng = $loc?->lng !== null ? (float) $loc->lng : null;
        $dir = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';
        $isMgr = self::isManager($inviter, $event);

        // Исключения: записанные, уже приглашённые на эту игру (любым способом), себя, неактивные, боты, отказавшиеся от приглашений
        $registered = DB::table('event_registrations')->where('occurrence_id', $occ->id)->whereNull('cancelled_at')
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', 'confirmed'))->select('user_id');
        $invited = DB::table('event_invites')->where('occurrence_id', $occ->id)->select('to_user_id');
        $invitedLegacy = DB::table('user_notifications')->where('type', 'event_invite')
            ->whereRaw("(payload->>'occurrence_id') = ?", [(string) $occ->id])->select('user_id');

        $users = User::withoutGlobalScopes()->from('users as u')
            ->whereNull('u.deleted_at')->whereNull('u.merged_into_user_id')
            ->where(fn ($w) => $w->whereNull('u.is_bot')->orWhere('u.is_bot', false))
            ->where('u.id', '!=', $inviter->id)
            ->where('u.accept_invites', true)
            ->whereNotIn('u.id', $registered)->whereNotIn('u.id', $invited)->whereNotIn('u.id', $invitedLegacy);

        // Допуск по рейтингу мероприятия
        [$min, $max] = RatingRangeService::bounds($occ, $event, $dir);
        if ($isMgr) {
            // Приглашает организатор/помощник/тренер: нижняя граница — по заявленному рейтингу, неподтверждённые тоже показываются
            // (приглашение даст им допуск в обход диапазона, см. InviteAdmissionService); верхняя — как при записи
            $ratingParts = [];
            $ratingBind = [];
            if ($min !== null) {
                $ratingParts[] = "u.{$dir}_rating >= ?";
                $ratingBind[] = $min;
            }
            if ($max !== null) {
                $ratingParts[] = RatingRangeService::upperRatingSql($dir, 'u') . ' <= ?';
                $ratingBind[] = $max;
            }
            if ($ratingParts) {
                $users->whereRaw('(' . implode(' AND ', $ratingParts) . ')', $ratingBind);
            }
        } else {
            // Приглашает игрок: только с ПОДТВЕРЖДЁННЫМ рейтингом (метка «синяя розетка») И проходящие допуск мероприятия
            [$ratingSql, $ratingBind] = RatingRangeService::sqlCondition($dir, $min, $max, 'u');
            $users->whereRaw($ratingSql, $ratingBind);
            // подтверждён: N+ матчей, либо подтверждение (организатор/помощник/админ/запуск), но не самоподтверждение; точная проверка — ниже в PHP
            $users->where(function ($w) use ($dir) {
                $w->where("u.{$dir}_rating_games", '>=', PlayerRatingService::reliableMatches())
                    ->orWhere(function ($c) use ($dir) {
                        $c->whereNotNull("u.{$dir}_rating_confirmed_at")
                            ->where(fn ($x) => $x->whereNull("u.{$dir}_rating_confirmed_by")->orWhereColumn("u.{$dir}_rating_confirmed_by", '!=', 'u.id'));
                    });
            });
        }
        // Без рейтинга в направлении мероприятия — не показываем нигде (даже если границ рейтинга у игры нет)
        $users->whereNotNull("u.{$dir}_rating");

        // Жёсткий допуск по полу (only_male / only_female), как при записи; квотные политики (5050, mixed_limited) — не допуск
        $genderPolicy = (string) ($event->gameSettings?->gender_policy ?? 'mixed_open');
        if ($genderPolicy === 'only_male') {
            $users->whereRaw("LOWER(TRIM(COALESCE(u.gender, ''))) IN ('m', 'male')");
        } elseif ($genderPolicy === 'only_female') {
            $users->whereRaw("LOWER(TRIM(COALESCE(u.gender, ''))) IN ('f', 'female')");
        }

        // Расстояние до площадки игры по площадкам, где играли за 365 дней (минимум)
        $distMap = [];
        if ($lat !== null && $lng !== null) {
            $rows = DB::table('event_registrations as er')
                ->join('event_occurrences as o', 'o.id', '=', 'er.occurrence_id')
                ->join('events as e', 'e.id', '=', 'o.event_id')
                ->join('locations as l', 'l.id', '=', 'e.location_id')
                ->whereNull('er.cancelled_at')->where(fn ($w) => $w->whereNull('er.status')->orWhere('er.status', 'confirmed'))
                ->where('o.starts_at', '>', now()->subDays(365))->where('o.starts_at', '<', now())
                ->whereNotNull('l.lat')->whereNotNull('l.lng')
                ->groupBy('er.user_id')
                ->selectRaw('er.user_id, MIN(6371 * ACOS(LEAST(1.0, COS(RADIANS(?)) * COS(RADIANS(l.lat)) * COS(RADIANS(l.lng) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(l.lat))))) as km, BOOL_OR(l.id = ?) as same_venue',
                    [$lat, $lng, $lat, (int) $event->location_id])
                ->get();
            foreach ($rows as $r) {
                $distMap[(int) $r->user_id] = ['km' => (float) $r->km, 'same' => (bool) $r->same_venue];
            }
        }
        $areaIds = array_keys(array_filter($distMap, fn ($d) => $d['same'] || $d['km'] <= $radiusKm));

        // Геопозиция (user_geo): только свежая (7 дней), только у согласившихся; расстояние от площадки игры
        $geoMap = [];
        if ($lat !== null && $lng !== null && config('geo.sharing_enabled')) {
            $grows = DB::table('user_geo as g')->join('users as gu', 'gu.id', '=', 'g.user_id')->where('gu.geo_sharing', true)
                ->where('g.updated_at', '>', now()->subDays((int) config('geo.fresh_days', 7)))
                ->selectRaw('g.user_id, 6371 * ACOS(LEAST(1.0, COS(RADIANS(?)) * COS(RADIANS(g.lat)) * COS(RADIANS(g.lng) - RADIANS(?)) + SIN(RADIANS(?)) * SIN(RADIANS(g.lat)))) as km', [$lat, $lng, $lat])
                ->get();
            foreach ($grows as $r) {
                if ((float) $r->km <= $radiusKm) {
                    $geoMap[(int) $r->user_id] = (float) $r->km;
                }
            }
        }
        $geoIds = array_keys($geoMap);
        $geoOnly = !empty($opts['geo_only']) && config('geo.sharing_enabled');

        // Фильтр «Город»: по умолчанию город площадки; null — без ограничения по городу профиля
        $cityId = array_key_exists('city', $opts) ? ($opts['city'] ? (int) $opts['city'] : null) : ($loc?->city_id ? (int) $loc->city_id : null);

        if ($onlyIds !== null) {
            $users->whereIn('u.id', $onlyIds);
        } elseif (mb_strlen($q) >= 2) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], mb_strtolower($q)) . '%';
            $users->where(fn ($w) => $w->whereRaw('LOWER(u.last_name) LIKE ?', [$like])->orWhereRaw('LOWER(u.first_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(u.name) LIKE ?', [$like]));
        } elseif ($geoOnly) {
            $users->whereIn('u.id', $geoIds ?: [0]);
        } else {
            // геопозиция и «играл рядом» не зависят от города в профиле; город профиля — только если фильтр города задан
            $users->where(function ($w) use ($areaIds, $geoIds, $cityId) {
                $w->whereIn('u.id', array_values(array_unique(array_merge($areaIds, $geoIds))) ?: [0]);
                if ($cityId) {
                    $w->orWhere('u.city_id', $cityId);
                }
            });
        }

        $found = $users->select('u.*')->limit($onlyIds !== null ? 200 : 120)->get();
        if ($found->isEmpty()) {
            return collect();
        }

        $cityNames = DB::table('cities')->whereIn('id', $found->pluck('city_id')->filter()->unique()->all() ?: [0])->pluck('name', 'id');
        $withChannel = $this->channelUserIds($found->pluck('id')->all());
        $lastActive = DB::table('event_registrations')->whereIn('user_id', $found->pluck('id'))->groupBy('user_id')->selectRaw('user_id, MAX(created_at) m')->pluck('m', 'user_id');
        $guard = app(EventRegistrationGuard::class);
        $minors = app(MinorsAccessService::class);
        $occ->loadMissing('event');

        $items = collect();
        foreach ($found as $u) {
            $d = $distMap[$u->id] ?? null;
            $inGeo = isset($geoMap[(int) $u->id]);
            $inArea = $d && ($d['same'] || $d['km'] <= $radiusKm);
            $inCity = $cityId && (int) $u->city_id === (int) $cityId;
            $source = $inGeo ? 'geo' : ($inArea ? 'area' : ($inCity ? 'city' : 'search'));

            // Допуск: возраст/личные данные/уровень/пол (как при записи, без окна регистрации)
            $res = $guard->checkStaticEligibility($u, $occ);
            $grants = false;
            if (!$res->allowed) {
                // организатор/помощник/тренер: единственная причина — «рейтинг подходит по заявленному, но не подтверждён» (PENDING):
                // показываем, приглашение даст допуск
                $pending = $isMgr && RatingRangeService::check($u, $dir, $min, $max) === RatingRangeService::PENDING
                    ? RatingRangeService::pendingMessage($u, $dir, $min, $max) : null;
                if ($pending === null || collect($res->errors)->contains(fn ($e) => $e !== $pending)) {
                    continue;
                }
                $grants = true;
            }
            // игрок приглашает только игроков с подтверждённым рейтингом (любой источник подтверждения, см. PlayerRatingService::isConfirmed)
            if (!$isMgr && !PlayerRatingService::isConfirmed($u, $dir)) {
                continue;
            }
            // Подростки (MinorsAccess): строгий режим и отказ/уровень — никогда; без одобрения организатора приглашает только организатор/тренер
            if (MinorsAccessService::isMinorAt($u, $occ->starts_at)) {
                $st = $minors->evaluate($u, $event, $occ)['status'];
                if (in_array($st, [MinorsAccessService::STRICT, MinorsAccessService::REJECTED, MinorsAccessService::LEVEL], true)) {
                    continue;
                }
                if ($st !== MinorsAccessService::PASS && !$isMgr) {
                    continue;
                }
            }

            $items->push([
                'user' => $u,
                'source' => $source,
                'km' => $inGeo ? $geoMap[(int) $u->id] : ($d ? $d['km'] : null),
                'same_venue' => !$inGeo && ($d['same'] ?? false),
                'city_name' => (string) ($cityNames[$u->city_id] ?? ''),
                'has_channel' => isset($withChannel[(int) $u->id]),
                'grants' => $grants,
                'last' => (string) ($lastActive[$u->id] ?? ''),
            ]);
        }

        // Сортировка: источник (площадка → город → поиск), без канала ниже, расстояние, недавняя активность
        $rank = ['geo' => 0, 'area' => 1, 'city' => 2, 'search' => 3];
        $sorted = $items->sort(function ($a, $b) use ($rank) {
            return [$rank[$a['source']], $a['has_channel'] ? 0 : 1, $a['same_venue'] ? 0 : 1, $a['km'] ?? 9999, $b['last']]
                <=> [$rank[$b['source']], $b['has_channel'] ? 0 : 1, $b['same_venue'] ? 0 : 1, $b['km'] ?? 9999, $a['last']];
        })->values();

        return $onlyIds !== null ? $sorted : $sorted->take(self::LIST_LIMIT);
    }

    /** id игроков, до которых дойдёт хоть один внешний канал (Telegram/MAX/VK/push). @return array<int,true> */
    private function channelUserIds(array $ids): array
    {
        $out = [];
        foreach (User::query()->whereIn('id', $ids)->get(['id', 'telegram_notify_chat_id', 'telegram_notifications_enabled', 'max_chat_id', 'max_notifications_enabled', 'vk_notify_user_id', 'vk_notifications_enabled']) as $u) {
            if ((!empty($u->telegram_notify_chat_id) && $u->telegram_notifications_enabled !== false)
                || (!empty($u->max_chat_id) && $u->max_notifications_enabled)
                || (!empty($u->vk_notify_user_id) && $u->vk_notifications_enabled)) {
                $out[(int) $u->id] = true;
            }
        }
        foreach (DB::table('device_tokens')->whereIn('user_id', $ids)->where('is_active', true)->whereIn('platform', ['ios', 'android'])->distinct()->pluck('user_id') as $id) {
            $out[(int) $id] = true;
        }

        return $out;
    }

    /** Приглашений получателю за последние сутки. */
    public static function recipientToday(int $userId): int
    {
        return DB::table('event_invites')->where('to_user_id', $userId)->where('sent_at', '>', now()->subDay())->count();
    }
}
