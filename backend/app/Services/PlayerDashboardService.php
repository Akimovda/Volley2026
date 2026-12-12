<?php

namespace App\Services;

use App\Models\CourtBooking;
use App\Models\Friendship;
use App\Models\OrganizerMinorApproval;
use App\Models\User;
use App\Models\UserTeam;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Данные дашборда «Профиль игрока» (/profile): рейтинг, приглашения и запросы, события на 7 дней, плитки, блок организатора.
 * Всё считается для одного игрока; пустые блоки отдаёт пустыми — вид их скрывает.
 */
class PlayerDashboardService
{
    public const CALENDAR_DAYS = 7;

    public function build(User $user): array
    {
        $scope = level_terminology_scope_for_user($user);
        $tz = $user->timezone ?: 'Europe/Moscow';

        return [
            'ratings'   => ['classic' => $this->rating($user, 'classic', $scope), 'beach' => $this->rating($user, 'beach', $scope)],
            'invites'   => $this->invites($user),
            'calendar'  => $this->calendar($user, $tz),
            'tiles'     => $this->tiles($user),
            'organizer' => $this->organizer($user),
        ];
    }

    /** Карточка рейтинга по направлению; null — уровня нет («Уровень не указан»). */
    public function rating(User $user, string $dir, string $scope): ?array
    {
        $level = $user->{$dir . '_level'} ?? null;
        $level = ($level === null || $level === '') ? null : (int) $level;
        $rating = PlayerRatingService::rating($user, $dir);
        if ($level === null && $rating === null) {
            return null;
        }
        $level ??= LevelScaleService::platformLevelForRating((string) $rating);

        $max = LevelScaleService::PLATFORM_LEVELS;
        $next = $level < $max ? $level + 1 : null;
        $from = (float) LevelScaleService::platformRatingFrom($level);
        $nextFrom = $next ? (float) LevelScaleService::platformRatingFrom($next) : null;
        $left = ($next && $rating !== null) ? max(0.0, round($nextFrom - $rating, 2)) : null;
        $pct = ($next && $rating !== null && $nextFrom > $from) ? (int) round(max(0, min(1, ($rating - $from) / ($nextFrom - $from))) * 100) : null;

        return [
            'dir'      => $dir,
            'level'    => $level,
            'name'     => level_name($level, $scope),
            'rating'   => $rating,
            'num'      => level_rating_text($user, $dir),
            'hint'     => level_provisional_text($user, $dir) ?: level_pending_text($user, $dir),
            'pending'  => level_pending_text($user, $dir) !== '',
            'next'     => $next ? level_name($next, $scope) : null,
            'left'     => $left !== null ? number_format($left, 2, '.', '') : null,
            'pct'      => $pct,
            'color'    => level_color($level, $scope),
        ];
    }

    /** Приглашения и запросы, требующие ответа игрока: в команду, записаться вместе, замены. */
    public function invites(User $user): Collection
    {
        $id = (int) $user->id;
        $items = collect();

        $nextOcc = fn (string $eventCol) => "(select min(o.starts_at) from event_occurrences o where o.event_id = {$eventCol} and o.starts_at >= now() and o.cancelled_at is null)";

        // в команду (турнир)
        foreach (DB::table('event_team_invites as i')
            ->join('events as e', 'e.id', '=', 'i.event_id')
            ->leftJoin('event_teams as t', 't.id', '=', 'i.event_team_id')
            ->where('i.invited_user_id', $id)->where('i.status', 'pending')
            ->where(fn ($q) => $q->whereNull('i.expires_at')->orWhere('i.expires_at', '>', now()))
            ->selectRaw('i.id, i.token, i.created_at, e.id as event_id, e.title as event_title, t.name as team_name, ' . $nextOcc('e.id') . ' as starts_at')
            ->get() as $r) {
            $items->push([
                'kind'    => 'team',
                'title'   => $r->team_name ? __('dashboard.inv_team', ['team' => $r->team_name]) : __('dashboard.inv_team_plain'),
                'sub'     => $this->eventLine($r->event_title, $r->starts_at, $user),
                'event'   => url('/events/' . $r->event_id),
                'view'    => route('tournamentTeamInvites.show', $r->token),
                'accept'  => route('tournamentTeamInvites.accept', $r->token),
                'decline' => route('tournamentTeamInvites.decline', $r->token),
                'at'      => $r->created_at,
            ]);
        }

        // записаться вместе
        foreach (DB::table('event_registration_group_invites as g')
            ->join('events as e', 'e.id', '=', 'g.event_id')
            ->leftJoin('users as fu', 'fu.id', '=', 'g.from_user_id')
            ->where('g.to_user_id', $id)->where('g.status', 'pending')
            ->selectRaw('g.id, g.created_at, e.id as event_id, e.title as event_title, fu.first_name, fu.last_name, ' . $nextOcc('e.id') . ' as starts_at')
            ->get() as $r) {
            $from = trim(($r->first_name ?? '') . ' ' . mb_substr((string) ($r->last_name ?? ''), 0, 1) . ((string) ($r->last_name ?? '') !== '' ? '.' : ''));
            $items->push([
                'kind'    => 'group',
                'title'   => __('dashboard.inv_group'),
                'sub'     => $this->eventLine($r->event_title, $r->starts_at, $user) . ($from !== '' ? ' · ' . __('dashboard.inv_from', ['name' => $from]) : ''),
                'event'   => url('/events/' . $r->event_id),
                'view'    => null,
                'accept'  => route('events.group.accept', [$r->event_id, $r->id]),
                'decline' => route('events.group.decline', [$r->event_id, $r->id]),
                'at'      => $r->created_at,
            ]);
        }

        // замены: игроку предлагают заменить участника, он ещё не подтвердил
        foreach (DB::table('team_substitutions as s')
            ->leftJoin('tournament_leagues as l', 'l.id', '=', 's.league_id')
            ->leftJoin('event_occurrences as o', 'o.id', '=', 's.occurrence_id')
            ->leftJoin('events as e', 'e.id', '=', 'o.event_id')
            ->where('s.substitute_player_id', $id)->where('s.status', 'pending')->whereNull('s.substitute_confirmed_at')
            ->selectRaw('s.id, s.created_at, l.name as league_name, o.starts_at, o.id as occurrence_id, e.id as event_id, e.title as event_title')
            ->get() as $r) {
            $items->push([
                'kind'    => 'sub',
                'title'   => $r->league_name ? __('dashboard.inv_sub_league', ['league' => $r->league_name]) : __('dashboard.inv_sub'),
                'sub'     => $this->eventLine($r->event_title, $r->starts_at, $user),
                'event'   => $r->event_id ? url('/events/' . $r->event_id . '?occurrence=' . $r->occurrence_id) : null,
                'view'    => null,
                'accept'  => route('substitutions.confirm', $r->id),
                'decline' => route('substitutions.cancel', $r->id),
                'accept_label' => __('dashboard.inv_confirm'),
                'at'      => $r->created_at,
            ]);
        }

        return $items->sortByDesc('at')->values();
    }

    /** События и брони на ближайшие 7 дней по дням (в часовом поясе игрока). */
    public function calendar(User $user, string $tz): array
    {
        $start = Carbon::now($tz)->startOfDay();
        $end = $start->copy()->addDays(self::CALENDAR_DAYS);
        $days = [];
        for ($i = 0; $i < self::CALENDAR_DAYS; $i++) {
            $d = $start->copy()->addDays($i);
            $days[$d->toDateString()] = ['date' => $d, 'today' => $i === 0, 'items' => []];
        }

        $regs = DB::table('event_registrations as er')
            ->join('event_occurrences as eo', 'eo.id', '=', 'er.occurrence_id')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->where('er.user_id', $user->id)
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
            ->whereRaw("(er.status IS NULL OR er.status != 'cancelled')")
            ->whereNull('er.cancelled_at')->whereNull('eo.cancelled_at')
            ->where('eo.starts_at', '>=', $start->copy()->utc())->where('eo.starts_at', '<', $end->copy()->utc())
            ->select('e.id as event_id', 'e.title', 'eo.id as occurrence_id', 'eo.starts_at')
            ->orderBy('eo.starts_at')->get();
        foreach ($regs as $r) {
            $at = Carbon::parse($r->starts_at, 'UTC')->setTimezone($tz);
            $days[$at->toDateString()]['items'][] = ['at' => $at, 'time' => $at->format('H:i'), 'title' => $r->title, 'url' => url('/events/' . $r->event_id . '?occurrence=' . $r->occurrence_id)];
        }

        foreach (CourtBooking::active()->where('user_id', $user->id)
            ->where('starts_at', '>=', $start->copy()->utc())->where('starts_at', '<', $end->copy()->utc())
            ->with('court')->orderBy('starts_at')->get() as $b) {
            $at = $b->starts_at->copy()->setTimezone($tz);
            $days[$at->toDateString()]['items'][] = ['at' => $at, 'time' => $at->format('H:i'), 'title' => __('dashboard.cal_booking', ['court' => $b->court?->name ?: '']), 'url' => route('player.my-court-bookings')];
        }

        foreach ($days as &$d) {
            usort($d['items'], fn ($a, $b) => $a['at'] <=> $b['at']);
        }

        return array_values($days);
    }

    /** Плитки: показываются только существующие у игрока. Каждая: ['icon','title','sub','url']. */
    public function tiles(User $user): array
    {
        $id = (int) $user->id;
        $tiles = [];
        $liveReg = fn () => DB::table('event_registrations as er')->join('event_occurrences as eo', 'eo.id', '=', 'er.occurrence_id')
            ->where('er.user_id', $id)
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
            ->whereRaw("(er.status IS NULL OR er.status != 'cancelled')")
            ->whereNull('er.cancelled_at')->whereNull('eo.cancelled_at');

        $regTotal = (clone $liveReg())->count();
        if ($regTotal > 0) {
            $upcoming = (clone $liveReg())->where('eo.starts_at', '>=', now())->count();
            $tiles[] = ['icon' => 'calendar', 'title' => __('dashboard.tile_records'), 'sub' => $upcoming > 0 ? trans_choice('dashboard.n_upcoming', $upcoming, ['n' => $upcoming]) : __('dashboard.tile_records_history'), 'url' => route('player.my-bookings')];
        }

        $bookings = CourtBooking::where('user_id', $id)->count();
        if ($bookings > 0) {
            $active = CourtBooking::active()->where('user_id', $id)->where('starts_at', '>=', now())->count();
            $tiles[] = ['icon' => 'building', 'title' => __('dashboard.tile_courts'), 'sub' => $active > 0 ? trans_choice('dashboard.n_active_f', $active, ['n' => $active]) : __('dashboard.tile_records_history'), 'url' => route('player.my-court-bookings')];
        }

        $teams = UserTeam::where('user_id', $id)->count();
        if ($teams > 0) {
            $tiles[] = ['icon' => 'trophy', 'title' => __('dashboard.tile_teams'), 'sub' => trans_choice('dashboard.n_teams', $teams, ['n' => $teams]), 'url' => route('user.teams.index')];
        }

        if ($regTotal > 0) {
            $month = (clone $liveReg())->where('eo.starts_at', '<', now())->where('eo.starts_at', '>=', now()->subDays(30))->count();
            $tiles[] = ['icon' => 'chart', 'title' => __('dashboard.tile_stats'), 'sub' => trans_choice('dashboard.n_games_month', $month, ['n' => $month]), 'url' => route('profile.stats')];
        }

        if (DB::table('subscriptions')->where('user_id', $id)->exists()) {
            $n = DB::table('subscriptions')->where('user_id', $id)->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
            $tiles[] = ['icon' => 'id-card', 'title' => __('dashboard.tile_subs'), 'sub' => $n > 0 ? trans_choice('dashboard.n_active', $n, ['n' => $n]) : __('dashboard.tile_none_active'), 'url' => route('subscriptions.my')];
        }

        if (DB::table('coupons')->where('user_id', $id)->exists()) {
            $n = DB::table('coupons')->where('user_id', $id)->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
            $tiles[] = ['icon' => 'ticket', 'title' => __('dashboard.tile_coupons'), 'sub' => $n > 0 ? trans_choice('dashboard.n_available', $n, ['n' => $n]) : __('dashboard.tile_none_active'), 'url' => route('coupons.my')];
        }

        $lastPay = DB::table('payments')->where('user_id', $id)->max('created_at');
        if ($lastPay) {
            $tiles[] = ['icon' => 'card', 'title' => __('dashboard.tile_payments'), 'sub' => __('dashboard.tile_last', ['date' => Carbon::parse($lastPay)->format('d.m.Y')]), 'url' => route('profile.transactions')];
        }

        $friends = Friendship::where('user_id', $id)->count();
        if ($friends > 0) {
            $tiles[] = ['icon' => 'users', 'title' => __('dashboard.tile_friends'), 'sub' => (string) $friends, 'url' => route('friends.index')];
        }

        $schools = $user->schoolMemberships()->count();
        if ($schools > 0) {
            $tiles[] = ['icon' => 'building', 'title' => __('dashboard.tile_schools'), 'sub' => trans_choice('dashboard.n_schools', $schools, ['n' => $schools]), 'url' => url('/profile/settings#pset-game')];
        }

        if ($user->isTrainer()) {
            $tiles[] = ['icon' => 'user-check', 'title' => __('dashboard.tile_trainer'), 'sub' => __('dashboard.tile_trainer_on'), 'url' => url('/profile/complete?section=trainer#trainer')];
        }

        $premium = $user->activePremium();
        if ($premium) {
            $tiles[] = ['icon' => 'crown', 'title' => 'Premium', 'sub' => __('dashboard.tile_premium_until', ['date' => Carbon::parse($premium->expires_at)->format('d.m.Y')]), 'url' => route('premium.index')];
        }

        return $tiles;
    }

    /** «Организатору»: только организаторам, помощникам и админу; null — блок не показывать. */
    public function organizer(User $user): ?array
    {
        $orgIds = MinorsAccessService::organizerIdsFor($user);
        if (empty($orgIds)) {
            return null;
        }

        $regs24 = DB::table('event_registrations as er')->join('events as e', 'e.id', '=', 'er.event_id')
            ->whereIn('e.organizer_id', $orgIds)->where('er.created_at', '>=', now()->subDay())
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')->whereNull('er.cancelled_at')->count();

        $minorsWait = OrganizerMinorApproval::query()->whereIn('organizer_id', $orgIds)->where('status', OrganizerMinorApproval::PENDING)->count()
            + MinorsAccessService::unconfirmedLevels($orgIds)->count();

        return [
            'regs24'     => $regs24,
            'minorsWait' => $minorsWait,
            'tiles'      => [
                ['icon' => 'megaphone', 'title' => __('dashboard.org_events'), 'sub' => __('dashboard.org_events_s'), 'url' => route('organizer.my-events')],
                ['icon' => 'user-check', 'title' => __('dashboard.org_regs'), 'sub' => trans_choice('dashboard.n_regs_day', $regs24, ['n' => $regs24]), 'url' => route('organizer.my-events')],
                ['icon' => 'shield-check', 'title' => __('dashboard.org_minors'), 'sub' => $minorsWait > 0 ? __('dashboard.org_minors_wait') : __('dashboard.org_minors_ok'), 'url' => route('org.minors'), 'badge' => $minorsWait],
                ['icon' => 'chart', 'title' => __('dashboard.org_cabinet'), 'sub' => __('dashboard.org_cabinet_s'), 'url' => route('org.dashboard')],
            ],
        ];
    }

    private function eventLine(?string $title, $startsAt, User $user): string
    {
        $parts = array_filter([$title, $startsAt ? Carbon::parse($startsAt, 'UTC')->setTimezone($user->timezone ?: 'Europe/Moscow')->translatedFormat('j F') : null]);

        return implode(' · ', $parts);
    }
}
