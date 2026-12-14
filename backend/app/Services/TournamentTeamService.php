<?php

namespace App\Services;

use App\Jobs\ExpireEventTeamReserveJob;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\EventTeam;
use App\Models\EventTeamApplication;
use App\Models\EventTeamMember;
use App\Models\EventTeamMemberAudit;
use App\Models\EventTournamentSetting;
use App\Models\TournamentLeagueTeam;
use App\Models\TournamentSeasonEvent;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\TournamentPaymentService;
use Illuminate\Support\Str;

final class TournamentTeamService
{
    /** Лимит суммы рейтингов пары (tournament_max_rating_sum): включён на этапе 3, см. checkRequirements(). */
    private const MAX_RATING_SUM_ENABLED = true;

    /**
     * Сумма «верхних» рейтингов пары для лимита tournament_max_rating_sum. Модель v2 (F2): женщине в паре, где есть мужчина,
     * −rating.gender_offset (единый параметр); иначе без поправок, как раньше.
     */
    public static function pairRatingSum($members): float
    {
        $users = collect($members)->map(fn ($m) => $m->user)->filter();
        $hasMan = RatingModel::v2() && $users->contains(fn ($u) => ($u->gender ?? null) === 'm');
        $sum = 0.0;
        foreach ($users as $u) {
            $r = (float) (\App\Services\PlayerRatingService::upperRating($u, 'beach') ?? 0);
            if ($hasMan && ($u->gender ?? null) === 'f' && $r > 0) {
                $r = RatingModel::womanAdjusted($r);
            }
            $sum += $r;
        }

        return round($sum, 2);
    }

    public function createTeam(
        Event $event,
        User $captain,
        string $name,
        ?int $occurrenceId = null,
        ?string $teamKind = null,
        ?string $captainPositionCode = null,
        bool $autoApprove = false,
        bool $captainOnBench = false
    ): EventTeam {
        return DB::transaction(function () use ($event, $captain, $name, $occurrenceId, $teamKind, $captainPositionCode, $autoApprove, $captainOnBench) {
            $settings = $this->getSettings($event);

            $teamKind ??= $this->resolveTeamKindFromSettings($settings, (string) ($event->direction ?? 'classic'));
            
            $rolesPairKind = (string) $teamKind === 'beach_pair' && $event->registersByBeachRoles();

            if ($rolesPairKind) {
                if (!in_array($captainPositionCode, array_keys((array) (\App\Services\GameCalculator::beachRoles('2x2') ?? [])), true)) {
                    throw new DomainException('Для капитана пары нужно выбрать амплуа: Блокирующий или Защитник.');
                }
            } elseif ((string) $teamKind === 'classic_team') {
                if (empty($captainPositionCode)) {
                    throw new DomainException('Для капитана классической команды нужно указать амплуа.');
                }

                $scheme = $this->resolveScheme($event ?? $team->event, $settings);
                $allowedPositions = array_keys((array) config("volleyball.classic.{$scheme}.positions", []));

                if (!in_array($captainPositionCode, $allowedPositions, true)) {
                    throw new DomainException('Недопустимое амплуа капитана для этой схемы игры.');
                }
            } else {
                $captainPositionCode = null;
            }

            // Статус и позиция резерва при создании командой игроком (не autoApprove)
            $reservePos = null;
            $initialStatus = $autoApprove ? 'approved' : 'draft';

            if (!$autoApprove && $occurrenceId) {
                if ($event->season_id) {
                    // Лиговый турнир — статус submitted, лига добавляется ниже
                    $initialStatus = 'submitted';
                } elseif ($this->eventTournamentIsFull($event, $occurrenceId)) {
                    // Не-лиговый полный турнир → резерв
                    $reservePos = $this->nextEventReservePosition($event->id, $occurrenceId);
                    $initialStatus = 'submitted';
                }
            }

            // Капитан уже состоит в ДРУГОЙ активной команде этого же турнира/тура —
            // тот же запрет, что применяется к обычным участникам через inviteOrJoinMember().
            $this->assertNotInAnotherTeam($event->id, $occurrenceId, $captain->id);

            // Уникальный индекс (event_id, occurrence_id, name) — отдаём понятную ошибку вместо 500.
            $nameTaken = EventTeam::query()
                ->where('event_id', $event->id)
                ->where('occurrence_id', $occurrenceId)
                ->where('name', trim($name))
                ->exists();
            if ($nameTaken) {
                throw new DomainException('Команда с названием «' . trim($name) . '» уже есть в этом турнире. Выберите другое название.');
            }

            $team = EventTeam::query()->create([
                'event_id' => $event->id,
                'occurrence_id' => $occurrenceId,
                'captain_user_id' => $captain->id,
                'name' => trim($name),
                'team_kind' => $teamKind,
                'status' => $initialStatus,
                'reserve_position' => $reservePos,
                'invite_code' => $this->generateInviteCode(),
                'is_complete' => false,
                'last_checked_at' => now(),
                'confirmed_at' => $autoApprove ? now() : null,
                'meta' => null,
            ]);

            $member = EventTeamMember::query()->create([
                'event_team_id' => $team->id,
                'user_id' => $captain->id,
                'role_code' => 'captain',
                'team_role' => 'captain',
                'position_code' => $captainPositionCode,
                'confirmation_status' => 'confirmed',
                'position_order' => 1,
                'invited_by_user_id' => $captain->id,
                'joined_at' => now(),
                'responded_at' => now(),
                'confirmed_at' => now(),
                // капитан остаётся капитаном, но может начинать «на скамейке» (запасным) и выйти на замену позже
                'meta' => $captainOnBench ? ['on_bench' => true] : null,
            ]);

            $this->audit(
                team: $team,
                action: 'captain_added',
                userId: $captain->id,
                performedByUserId: $captain->id,
                newValue: [
                    'member_id' => $member->id,
                    'role_code' => 'captain',
                    'team_role' => 'captain',
                    'position_code' => $captainPositionCode,
                    'confirmation_status' => 'confirmed',
                ],
            );

            $fresh = $this->refreshTeamState($team->fresh());

            // Для лиговых турниров: добавляем команду в дивизион (active если есть место, reserve если нет)
            // Работает и для autoApprove (организатор через setup), и для self-регистрации
            if ($occurrenceId && $event->season_id) {
                try {
                    $seasonEvt = \App\Models\TournamentSeasonEvent::where('occurrence_id', $occurrenceId)->first();
                    if ($seasonEvt?->league_id) {
                        $league = \App\Models\TournamentLeague::find($seasonEvt->league_id);
                        if ($league) {
                            app(TournamentLeagueService::class)->addTeam(
                                league: $league,
                                team: $fresh,
                            );
                        }
                    }
                } catch (\InvalidArgumentException $e) {
                    if ($autoApprove) {
                        // Организатор: команда уже в лиге (sync создаёт через addTeam отдельно) — ок
                        report($e);
                    } else {
                        // Self-регистрация: нарушение требований → откат
                        $fresh->members()->delete();
                        $fresh->delete();
                        throw new \DomainException($e->getMessage());
                    }
                }
            }

            return $fresh;
        });
    }

    /**
     * Игрок не должен состоять в ДРУГОЙ активной команде этого же события/тура —
     * жёсткий запрет (не предупреждение). $exceptTeamId исключает текущую команду
     * из проверки (для добавления участника в уже существующую команду).
     */
    private function assertNotInAnotherTeam(int $eventId, ?int $occurrenceId, int $userId, ?int $exceptTeamId = null): void
    {
        $otherTeam = EventTeamMember::query()
            ->whereHas('team', function ($q) use ($eventId, $occurrenceId, $exceptTeamId) {
                $q->where('event_id', $eventId)
                    ->where('occurrence_id', $occurrenceId)
                    ->whereIn('status', ['ready', 'pending_members', 'submitted', 'confirmed', 'approved']);

                if ($exceptTeamId !== null) {
                    $q->where('id', '!=', $exceptTeamId);
                }
            })
            ->where('user_id', $userId)
            ->whereIn('confirmation_status', ['confirmed', 'joined'])
            ->with('team')
            ->first();

        if ($otherTeam) {
            throw new DomainException("Данный игрок есть в другой команде! ({$otherTeam->team->name})");
        }
    }

    /**
     * Получить доступные роли в команде
     */
    public function getTeamRoleOptions(): array
    {
        return [
            'captain' => 'Капитан',
            'player' => 'Основной игрок',
            'reserve' => 'Запасной',
        ];
    }

    /**
     * Получить доступные позиции (амплуа) для команды — только те, где ещё есть
     * свободный слот (учитывает confirmed-участников, включая запасных с назначенным
     * амплуа — см. getPositionCapacity()). Используется при добавлении НОВОГО участника
     * (organizer add / invite-ссылка), где занятые слоты выбирать не нужно.
     */
    /**
     * Пара «По амплуа» (пляжка 2×2, турнир team_beach с registration_by_roles): позиции blocker/defender, по одной на пару.
     * Работает через тот же механизм позиций, что и classic_team (ёмкость, проверка состава, смена позиции).
     */
    private function isRolesPair(EventTeam $team): bool
    {
        if ((string) $team->team_kind !== 'beach_pair') {
            return false;
        }
        $event = $team->relationLoaded('event') ? $team->event : $team->event()->first();
        if (!$event) {
            return false;
        }
        $event->loadMissing('gameSettings');

        return $event->registersByBeachRoles();
    }

    /** Команда выбирает позиции игроков: классика или пара «По амплуа». */
    private function teamUsesPositions(EventTeam $team): bool
    {
        return (string) $team->team_kind === 'classic_team' || $this->isRolesPair($team);
    }

    public function getAvailablePositionOptions(EventTeam $team): array
    {
        if (!$this->teamUsesPositions($team)) {
            return [];
        }

        $result = [];
        foreach ($this->getPositionCapacity($team) as $code => $info) {
            if ($info['current'] >= $info['max']) {
                continue;
            }
            $free = $info['max'] - $info['current'];
            $result[$code] = "{$info['label']} (свободно {$free} из {$info['max']})";
        }

        return $result;
    }
    
    /**
     * Лейбл позиции на русском
     */
    private function positionLabel(string $code): string
    {
        return match ($code) {
            'setter' => 'Связующий',
            'outside' => 'Доигровщик',
            'opposite' => 'Диагональный',
            'middle' => 'Центральный блокирующий',
            'libero' => 'Либеро',
            'blocker', 'defender' => position_name($code),
            default => $code,
        };
    }

    /**
     * Ёмкость по позициям для classic_team: сколько занято / сколько мест по каждой
     * позиции схемы. Считает confirmed-участников независимо от team_role (запасной,
     * которому назначили амплуа, занимает тот же слот, что и основной игрок) — это
     * согласуется с checkRequirements(), который тоже не разделяет по team_role.
     * Используется и для отображения, и для проверки при смене позиции участника.
     */
    public function getPositionCapacity(EventTeam $team): array
    {
        if (!$this->teamUsesPositions($team)) {
            return [];
        }

        $team->loadMissing(['event.tournamentSetting', 'members.user']);
        $settings = $this->getSettings($team->event);

        if ($this->isRolesPair($team)) {
            // Пара «По амплуа»: ровно Блокирующий + Защитник (роли берутся из той же конфигурации, что и слоты записи)
            $positions = (array) (\App\Services\GameCalculator::beachRoles('2x2') ?? ['blocker' => 1, 'defender' => 1]);
        } else {
            $scheme = $this->resolveScheme($event ?? $team->event, $settings);

            $positions = (array) config("volleyball.classic.{$scheme}.positions", []);
            if ($this->requiresLibero($settings, $scheme) && !array_key_exists('libero', $positions)) {
                $positions['libero'] = 1;
            }
        }

        // Слоты амплуа занимает только основной состав; у запасных амплуа — лишь пометка
        $confirmed = $team->members->where('confirmation_status', 'confirmed')
            ->filter(fn ($m) => $this->isOnField($m));

        $result = [];
        foreach ($positions as $code => $max) {
            $result[$code] = [
                'label'   => $this->positionLabel($code),
                'current' => $confirmed->where('position_code', $code)->count(),
                'max'     => (int) $max,
            ];
        }

        return $result;
    }

    /**
     * Разбивка укомплектованности по позициям для classic_team — для UI.
     */
    public function getPositionBreakdown(EventTeam $team): array
    {
        $rows = [];
        foreach ($this->getPositionCapacity($team) as $code => $info) {
            $rows[] = [
                'code'     => $code,
                'label'    => $info['label'],
                'current'  => $info['current'],
                'required' => $info['max'],
                'ok'       => $info['current'] >= $info['max'],
            ];
        }

        return $rows;
    }

    /**
     * Смена амплуа уже подтверждённого игрока (основного или запасного) капитаном/организатором.
     * Запрещает занять позицию, если по схеме турнира на неё уже набран лимит слотов
     * (запасной с назначенным амплуа занимает тот же слот, что и основной игрок).
     */
    public function changeMemberPosition(EventTeam $team, EventTeamMember $member, string $newPositionCode, int $performedByUserId): EventTeamMember
    {
        if (!$this->teamUsesPositions($team)) {
            throw new DomainException('Смена позиции доступна только для классических команд и пар «По амплуа».');
        }

        if ((int) $member->event_team_id !== (int) $team->id) {
            throw new DomainException('Игрок не состоит в этой команде.');
        }

        if (!in_array($member->team_role, ['player', 'captain', 'reserve'], true)) {
            throw new DomainException('Недопустимая роль участника.');
        }

        if ($member->confirmation_status !== 'confirmed') {
            throw new DomainException('Позицию можно менять только подтверждённым игрокам.');
        }

        $oldPositionCode = $member->position_code;
        if ($oldPositionCode === $newPositionCode) {
            return $member;
        }

        $capacity = $this->getPositionCapacity($team);
        if (!array_key_exists($newPositionCode, $capacity)) {
            throw new DomainException('Недопустимая позиция для этой схемы игры.');
        }

        $slot = $capacity[$newPositionCode];
        // запасной слот не занимает — лимит проверяем только для игрока основного состава
        if ($this->isOnField($member) && $slot['current'] >= $slot['max']) {
            throw new DomainException("Позиция «{$slot['label']}» уже занята ({$slot['current']} из {$slot['max']}).");
        }

        return DB::transaction(function () use ($team, $member, $newPositionCode, $oldPositionCode, $performedByUserId) {
            $member->position_code = $newPositionCode;
            if ($member->team_role !== 'captain') {
                $member->role_code = $newPositionCode;
            }
            $member->save();

            $this->audit(
                team: $team,
                action: 'position_changed',
                userId: $member->user_id,
                performedByUserId: $performedByUserId,
                oldValue: ['position_code' => $oldPositionCode],
                newValue: ['position_code' => $newPositionCode],
            );

            $this->refreshTeamState($team->fresh());

            return $member->fresh();
        });
    }

    /**
     * Ракировка: два подтверждённых игрока ОДНОЙ команды меняются амплуа
     * (связующий ↔ доигровщик и т.п.). Число игроков на каждой позиции не меняется,
     * поэтому лимиты позиций не проверяем. Капитанство и основа/запас не трогаются.
     */
    public function swapMemberPositions(EventTeam $team, EventTeamMember $a, EventTeamMember $b, int $performedByUserId): void
    {
        if (!$this->teamUsesPositions($team)) {
            throw new DomainException('Смена позиции доступна только для классических команд и пар «По амплуа».');
        }
        foreach ([$a, $b] as $m) {
            if ((int) $m->event_team_id !== (int) $team->id) {
                throw new DomainException('Игрок не состоит в этой команде.');
            }
            if ($m->confirmation_status !== 'confirmed') {
                throw new DomainException('Меняться амплуа могут только подтверждённые игроки.');
            }
            if (empty($m->position_code)) {
                throw new DomainException('У игрока не указано амплуа.');
            }
        }
        if ((int) $a->id === (int) $b->id) {
            throw new DomainException('Выберите другого игрока.');
        }
        if ($a->position_code === $b->position_code) {
            throw new DomainException('У игроков одинаковое амплуа — меняться нечем.');
        }

        DB::transaction(function () use ($team, $a, $b, $performedByUserId) {
            $posA = $a->position_code;
            $posB = $b->position_code;
            foreach ([[$a, $posA, $posB], [$b, $posB, $posA]] as [$m, $old, $new]) {
                $m->position_code = $new;
                if ($m->team_role !== 'captain') {
                    $m->role_code = $new;
                }
                $m->save();
                $this->audit(
                    team: $team,
                    action: 'position_changed',
                    userId: $m->user_id,
                    performedByUserId: $performedByUserId,
                    oldValue: ['position_code' => $old],
                    newValue: ['position_code' => $new, 'swap' => true],
                );
            }
            $this->refreshTeamState($team->fresh());
        });
    }

    /**
     * Перевод подтверждённого игрока между основным составом и запасными в рамках
     * одной команды (не путать с командным резервом/листом ожидания турнира —
     * здесь речь только про team_role внутри ростера одной команды).
     * Капитана переводить нельзя — для этого есть отдельная передача капитанства.
     */
    /** Капитан на скамейке (запасной на старте) — роль «капитан» при этом сохраняется. */
    /** Игрок в основном составе (капитан на скамейке — не в основе). */
    public function isOnField(EventTeamMember $member): bool
    {
        return $member->team_role === 'player'
            || ($member->team_role === 'captain' && !$this->isCaptainOnBench($member));
    }

    public function isCaptainOnBench(EventTeamMember $member): bool
    {
        return $member->team_role === 'captain' && !empty(($member->meta ?? [])['on_bench']);
    }

    /** Капитан уходит на скамейку / выходит на замену. Считается как запасной в проверке состава и лимитов. */
    public function setCaptainBench(EventTeam $team, EventTeamMember $member, bool $onBench, int $performedByUserId): EventTeamMember
    {
        if ($member->team_role !== 'captain') {
            throw new DomainException('Это действие только для капитана.');
        }
        if ($this->isCaptainOnBench($member) === $onBench) {
            return $member;
        }
        if ($onBench) {
            $limits = $this->getTeamLimits($team);
            $currentReserves = $team->members
                ->where('confirmation_status', 'confirmed')
                ->where('team_role', 'reserve')
                ->count();
            if ($currentReserves >= (int) $limits['reserve_max']) {
                throw new DomainException("Достигнут лимит запасных игроков ({$limits['reserve_max']}).");
            }
        }

        return DB::transaction(function () use ($team, $member, $onBench, $performedByUserId) {
            $meta = (array) ($member->meta ?? []);
            if ($onBench) {
                $meta['on_bench'] = true;
            } else {
                unset($meta['on_bench']);
            }
            $member->meta = $meta === [] ? null : $meta;
            $member->save();

            $this->audit(
                team: $team,
                action: 'captain_bench_changed',
                userId: $member->user_id,
                performedByUserId: $performedByUserId,
                oldValue: ['on_bench' => !$onBench],
                newValue: ['on_bench' => $onBench],
            );

            $this->refreshTeamState($team->fresh());

            return $member->fresh();
        });
    }

    /**
     * Замена: запасной (или капитан на скамейке) выходит в основу вместо выбранного игрока основного состава,
     * тот уходит на скамейку. Одна операция — лимит запасных не меняется, поэтому и не проверяется.
     * Игроки меняются и позициями (амплуа), чтобы вышедший играл на месте ушедшего.
     */
    public function swapMembers(EventTeam $team, EventTeamMember $in, EventTeamMember $out, int $performedByUserId): void
    {
        foreach ([$in, $out] as $m) {
            if ((int) $m->event_team_id !== (int) $team->id) {
                throw new DomainException('Игрок не состоит в этой команде.');
            }
            if ($m->confirmation_status !== 'confirmed') {
                throw new DomainException('Заменять можно только подтверждённых игроков.');
            }
        }
        if ((int) $in->id === (int) $out->id) {
            throw new DomainException('Выберите другого игрока для замены.');
        }

        $inOnBench  = $in->team_role === 'reserve' || $this->isCaptainOnBench($in);
        $outOnField = ($out->team_role === 'player' || ($out->team_role === 'captain' && !$this->isCaptainOnBench($out)));
        if (!$inOnBench) {
            throw new DomainException('Выйти на замену может только запасной игрок.');
        }
        if (!$outOnField) {
            throw new DomainException('Заменить можно только игрока основного состава.');
        }

        DB::transaction(function () use ($team, $in, $out, $performedByUserId) {
            $inPos  = $in->position_code;
            $outPos = $out->position_code;

            foreach ([[$out, true], [$in, false]] as [$m, $toBench]) {
                $old = $m->team_role === 'captain' ? ['on_bench' => $this->isCaptainOnBench($m)] : ['team_role' => $m->team_role];
                if ($m->team_role === 'captain') {
                    $meta = (array) ($m->meta ?? []);
                    if ($toBench) {
                        $meta['on_bench'] = true;
                    } else {
                        unset($meta['on_bench']);
                    }
                    $m->meta = $meta === [] ? null : $meta;
                    $action = 'captain_bench_changed';
                    $new = ['on_bench' => $toBench];
                } else {
                    $m->team_role = $toBench ? 'reserve' : 'player';
                    $action = 'team_role_changed';
                    $new = ['team_role' => $m->team_role];
                }
                $other = $m === $out ? $in : $out;
                if ($outPos && $inPos !== $outPos) {
                    // вышедший занимает амплуа заменяемого; тот уходит на скамейку с амплуа вышедшего (или прежним, если у запасного его не было)
                    $m->position_code = $m === $in ? $outPos : ($inPos ?: $outPos);
                    if ($m->team_role !== 'captain') {
                        $m->role_code = $m->position_code;
                    }
                }
                $m->save();
                $this->audit(
                    team: $team,
                    action: $action,
                    userId: $m->user_id,
                    performedByUserId: $performedByUserId,
                    oldValue: $old,
                    newValue: $new,
                    meta: ['swap_with_user_id' => $other->user_id],
                );
            }

            $this->refreshTeamState($team->fresh());
        });
    }

    public function changeMemberTeamRole(EventTeam $team, EventTeamMember $member, string $newTeamRole, int $performedByUserId): EventTeamMember
    {
        if ((int) $member->event_team_id !== (int) $team->id) {
            throw new DomainException('Игрок не состоит в этой команде.');
        }

        if (!in_array($newTeamRole, ['player', 'reserve'], true)) {
            throw new DomainException('Недопустимая роль участника.');
        }

        if ($member->confirmation_status !== 'confirmed') {
            throw new DomainException('Роль можно менять только подтверждённым игрокам.');
        }

        // Капитан не теряет капитанство: «запасной» для него — это скамейка (флаг on_bench), с которой он может выйти на замену
        if ($member->team_role === 'captain') {
            return $this->setCaptainBench($team, $member, $newTeamRole === 'reserve', $performedByUserId);
        }

        $oldTeamRole = $member->team_role;
        if ($oldTeamRole === $newTeamRole) {
            return $member;
        }

        if ($newTeamRole === 'reserve') {
            $limits = $this->getTeamLimits($team);
            $currentReserves = $team->members
                ->where('confirmation_status', 'confirmed')
                ->where('team_role', 'reserve')
                ->count() + ($team->members->contains(fn ($m) => $m->confirmation_status === 'confirmed' && $this->isCaptainOnBench($m)) ? 1 : 0);

            if ($currentReserves >= (int) $limits['reserve_max']) {
                throw new DomainException("Достигнут лимит запасных игроков ({$limits['reserve_max']}).");
            }
        }

        return DB::transaction(function () use ($team, $member, $newTeamRole, $oldTeamRole, $performedByUserId) {
            $member->team_role = $newTeamRole;
            if ($newTeamRole === 'player' && $this->teamUsesPositions($team)) {
                // выход в основу без замены: если его амплуа не задано или слот занят — берём первое свободное
                $capacity = $this->getPositionCapacity($team);
                $cur = $member->position_code;
                $ok = $cur && isset($capacity[$cur]) && $capacity[$cur]['current'] < $capacity[$cur]['max'];
                if (!$ok) {
                    foreach ($capacity as $code => $info) {
                        if ($info['current'] < $info['max']) {
                            $member->position_code = $code;
                            $member->role_code = $code;
                            break;
                        }
                    }
                }
            }
            $member->save();

            $this->audit(
                team: $team,
                action: 'team_role_changed',
                userId: $member->user_id,
                performedByUserId: $performedByUserId,
                oldValue: ['team_role' => $oldTeamRole],
                newValue: ['team_role' => $newTeamRole],
            );

            $this->refreshTeamState($team->fresh());

            return $member->fresh();
        });
    }

    /**
     * Пригласить или добавить участника в команду
     */
    /**
     * Организатор/админ напрямую добавляет игрока в команду без invite-flow.
     * Игрок сразу confirmed, получает уведомление «Организатор добавил вас в команду».
     */
    public function addMemberByOrganizer(
        EventTeam $team,
        User $player,
        User $organizer,
        string $teamRole = 'player',
        ?string $positionCode = null,
        bool $overrideRange = false,
        bool $confirmRating = false
    ): EventTeamMember {
        $isAdmin     = ($organizer->role ?? null) === 'admin';
        $isEventOrg  = $team->event?->organizer_id
            ? (int) $team->event->organizer_id === (int) $organizer->id
            : false;

        if (!$isAdmin && !$isEventOrg) {
            throw new DomainException('Добавить игрока напрямую может только организатор мероприятия или администратор.');
        }

        // Используем inviteOrJoinMember с autoConfirm=true (содержит все проверки).
        // enforceGenderEligibility=false — гендерное несоответствие здесь НЕ
        // блокирует добавление (по решению задачи), только предупреждение —
        // см. TournamentTeamController::addMemberByOrganizer() (teamGenderWarnings()
        // + genderIssueFor() после успешного добавления).
        $member = $this->inviteOrJoinMember(
            team: $team,
            user: $player,
            invitedByUserId: $organizer->id,
            teamRole: $teamRole,
            positionCode: $positionCode,
            autoConfirm: true,
            enforceGenderEligibility: false,
            overrideRange: $overrideRange,
        );

        // «Подтвердить рейтинг» — только по праву (RatingAdjustAccess); само добавление рейтинг НЕ подтверждает
        if ($confirmRating && \App\Services\RatingAdjustAccess::canConfirm($organizer, $player)) {
            $evDir = (($team->event?->direction ?? 'classic') === 'beach') ? 'beach' : 'classic';
            \App\Services\PlayerRatingService::confirm($player, $evDir, $organizer);
        }

        // Уведомление игроку
        try {
            $event   = $team->event ?: $team->event()->first();
            $teamUrl = route('tournamentTeams.show', [$team->event_id, $team->id]);

            $isPair  = (string) $team->team_kind === 'beach_pair';
            $title   = __($isPair ? 'events.org_added_title_pair' : 'events.org_added_title_team');
            $body    = __('events.org_added_body', [
                'team'  => $team->name,
                'event' => $event?->title ?? '',
            ]);
            $bodyAction = __('events.tapp_action_open', ['url' => $teamUrl]);

            app(\App\Services\UserNotificationService::class)->create(
                userId: (int) $player->id,
                type:   'tournament_organizer_added',
                title:  $title,
                body:   $body . "\n\n" . $bodyAction,
                payload: [
                    'event_id'    => $team->event_id,
                    'team_id'     => $team->id,
                    'team_url'    => $teamUrl,
                    'button_text' => __('events.tinv_revoke_btn') !== '✕ Отозвать' ? 'Открыть' : 'Открыть',
                    'button_url'  => $teamUrl,
                ],
                channels: ['in_app', 'telegram', 'vk', 'max']
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return $member;
    }

    public function inviteOrJoinMember(
        EventTeam $team,
        User $user,
        ?int $invitedByUserId = null,
        string $teamRole = 'player',
        ?string $positionCode = null,
        bool $autoConfirm = false,
        bool $enforceGenderEligibility = true,
        bool $overrideRange = false
    ): EventTeamMember {
        return DB::transaction(function () use ($team, $user, $invitedByUserId, $teamRole, $positionCode, $autoConfirm, $enforceGenderEligibility, $overrideRange) {
            $existing = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                throw new DomainException('Этот игрок уже есть в составе команды.');
            }

            // Игрок уже состоит в ДРУГОЙ активной команде этого же турнира/тура —
            // жёсткий запрет (не предупреждение), тот же паттерн, что в joinRequest().
            $this->assertNotInAnotherTeam($team->event_id, $team->occurrence_id, $user->id, $team->id);

            // Проверка соответствия игрока требованиям мероприятия. Пол — отдельным
            // флагом: при добавлении организатором (addMemberByOrganizer) это НЕ
            // блокирует (только предупреждение выше по стеку), остальные пункты
            // (уровень/возраст/профиль) продолжают блокировать как и раньше.
            $event = $team->event ?: $team->event()->first();
            if ($event) {
                $issues = app(MemberEligibilityService::class)->checkMember($user, $event, $enforceGenderEligibility, !$overrideRange);
                if (!empty($issues)) {
                    throw new DomainException('Игрок не соответствует требованиям мероприятия: ' . implode('; ', $issues));
                }
            }

            if ($teamRole === 'captain') {
                $hasCaptain = EventTeamMember::query()
                    ->where('event_team_id', $team->id)
                    ->where('team_role', 'captain')
                    ->exists();
    
                if ($hasCaptain) {
                    throw new DomainException('В команде уже есть капитан.');
                }
                
                if (!$autoConfirm) {
                    throw new DomainException('Капитан должен добавляться сразу подтверждённым.');
                }
            }
    
            $rolesPair = $this->isRolesPair($team);

            if ((string) $team->team_kind === 'beach_pair' && !$rolesPair && !empty($positionCode)) {
                throw new DomainException('Для пляжного волейбола позиция не используется.');
            }
    
            if ((string) $team->team_kind === 'classic_team' || $rolesPair) {
                if (in_array($teamRole, ['player', 'captain'], true) && empty($positionCode)) {
                    throw new DomainException($rolesPair
                        ? 'Выберите амплуа в паре: Блокирующий или Защитник.'
                        : 'Для основного состава классического волейбола нужно указать амплуа.');
                }
    
                if (!empty($positionCode)) {
                    $allowedPositions = array_keys($this->getAvailablePositionOptions($team));
    
                    if (!in_array($positionCode, $allowedPositions, true)) {
                        throw new DomainException($rolesPair
                            ? 'В паре уже есть игрок с таким амплуа — выберите противоположное (Блокирующий + Защитник).'
                            : 'Недопустимая позиция для этой схемы игры.');
                    }
                }
    
                if (!in_array($teamRole, ['player', 'captain'], true)) {
                    $positionCode = null;
                }
            }
    
            if ($rolesPair && !empty($positionCode)) {
                // Пара из двух одинаковых амплуа запрещена: учитываем и ожидающих ответа (invited/joined)
                $sameRole = EventTeamMember::query()
                    ->where('event_team_id', $team->id)
                    ->whereIn('confirmation_status', ['invited', 'joined', 'confirmed'])
                    ->where('position_code', $positionCode)
                    ->exists();
                if ($sameRole) {
                    throw new DomainException('В паре уже есть игрок с таким амплуа — выберите противоположное (Блокирующий + Защитник).');
                }
            }

            $limits = $this->getTeamLimits($team);
    
            $currentTotal = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->whereIn('confirmation_status', ['invited', 'joined', 'confirmed'])
                ->count();
    
            if ($currentTotal >= (int) $limits['total_max']) {
                throw new DomainException("Достигнут максимальный размер команды ({$limits['total_max']})");
            }
    
            if ($teamRole === 'reserve') {
                $currentReserves = EventTeamMember::query()
                    ->where('event_team_id', $team->id)
                    ->where('team_role', 'reserve')
                    ->whereIn('confirmation_status', ['invited', 'joined', 'confirmed'])
                    ->count();
                // капитан на скамейке занимает запасное место
                $currentReserves += EventTeamMember::query()
                    ->where('event_team_id', $team->id)->where('team_role', 'captain')->where('confirmation_status', 'confirmed')->get()
                    ->filter(fn ($m) => $this->isCaptainOnBench($m))->count();
    
                if ($currentReserves >= (int) $limits['reserve_max']) {
                    throw new DomainException("Достигнут лимит запасных игроков ({$limits['reserve_max']})");
                }
            }
    
            $roleCode = $positionCode ?: $teamRole;
    
            $member = EventTeamMember::query()->create([
                'event_team_id' => $team->id,
                'user_id' => $user->id,
                'role_code' => $roleCode,
                'team_role' => $teamRole,
                'position_code' => $positionCode,
                'confirmation_status' => $autoConfirm ? 'confirmed' : 'joined',
                'position_order' => null,
                'invited_by_user_id' => $invitedByUserId,
                'joined_at' => now(),
                'responded_at' => now(),
                'confirmed_at' => $autoConfirm ? now() : null,
                // ручное добавление в обход диапазона/надёжной силы: помечаем, чтобы подача заявки не отклонила игрока
                'meta' => $overrideRange ? ['range_override' => true, 'range_override_by' => $invitedByUserId] : null,
            ]);
    
            $this->audit(
                team: $team,
                action: $autoConfirm ? 'member_confirmed' : 'member_joined',
                userId: $user->id,
                performedByUserId: $invitedByUserId,
                newValue: [
                    'member_id' => $member->id,
                    'role_code' => $roleCode,
                    'team_role' => $teamRole,
                    'position_code' => $positionCode,
                    'confirmation_status' => $member->confirmation_status,
                ],
            );
    
            $this->refreshTeamState($team->fresh());
    
            return $member;
        });
    }

    public function confirmMember(EventTeam $team, int $memberId, User $performedBy): EventTeam
    {
        return DB::transaction(function () use ($team, $memberId, $performedBy) {
            $member = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->where('id', $memberId)
                ->first();

            if (!$member) {
                throw new DomainException('Участник команды не найден.');
            }

            $wasRequested = $member->confirmation_status === 'requested';

            $old = [
                'confirmation_status' => $member->confirmation_status,
                'confirmed_at' => $member->confirmed_at,
            ];

            $member->update([
                'confirmation_status' => 'confirmed',
                'responded_at' => now(),
                'confirmed_at' => now(),
            ]);

            $this->audit(
                team: $team,
                action: 'member_confirmed',
                userId: $member->user_id,
                performedByUserId: $performedBy->id,
                oldValue: $old,
                newValue: [
                    'confirmation_status' => 'confirmed',
                    'confirmed_at' => $member->confirmed_at,
                ],
            );

            // Если это был запрос на вступление — отклоняем остальные запросы
            if ($wasRequested) {
                $otherRequests = EventTeamMember::where('event_team_id', $team->id)
                    ->where('id', '!=', $member->id)
                    ->where('confirmation_status', 'requested')
                    ->get();

                foreach ($otherRequests as $other) {
                    $other->update(['confirmation_status' => 'declined', 'responded_at' => now()]);
                    $this->notifyUser(
                        userId: (int) $other->user_id,
                        type: 'team_join_declined',
                        title: 'Заявка на вступление отклонена',
                        body: "Место в паре «{$team->name}» занято другим игроком.",
                        payload: ['team_id' => $team->id, 'event_id' => $team->event_id],
                    );
                }

                // Уведомляем принятого игрока
                $this->notifyUser(
                    userId: (int) $member->user_id,
                    type: 'team_join_accepted',
                    title: 'Заявка на вступление принята',
                    body: "Капитан принял вашу заявку в пару «{$team->name}».",
                    payload: ['team_id' => $team->id, 'event_id' => $team->event_id],
                );
            }

            return $this->refreshTeamState($team->fresh());
        });
    }

    public function declineMember(EventTeam $team, int $memberId, User $performedBy): EventTeam
    {
        return DB::transaction(function () use ($team, $memberId, $performedBy) {
            $member = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->where('id', $memberId)
                ->first();

            if (!$member) {
                throw new DomainException('Участник команды не найден.');
            }

            $wasRequested = $member->confirmation_status === 'requested';

            $old = [
                'confirmation_status' => $member->confirmation_status,
            ];

            $member->update([
                'confirmation_status' => 'declined',
                'responded_at' => now(),
            ]);

            $this->audit(
                team: $team,
                action: 'member_declined',
                userId: $member->user_id,
                performedByUserId: $performedBy->id,
                oldValue: $old,
                newValue: ['confirmation_status' => 'declined'],
            );

            if ($wasRequested) {
                $this->notifyUser(
                    userId: (int) $member->user_id,
                    type: 'team_join_declined',
                    title: 'Заявка на вступление отклонена',
                    body: "Капитан отклонил вашу заявку в пару «{$team->name}».",
                    payload: ['team_id' => $team->id, 'event_id' => $team->event_id],
                );
            }

            return $this->refreshTeamState($team->fresh());
        });
    }

    public function removeMember(EventTeam $team, int $memberId, User $performedBy): EventTeam
    {
        return DB::transaction(function () use ($team, $memberId, $performedBy) {
            $member = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->where('id', $memberId)
                ->first();

            if (!$member) {
                throw new DomainException('Участник команды не найден.');
            }

            if ((int) $member->user_id === (int) $team->captain_user_id) {
                throw new DomainException('Нельзя удалить капитана из команды.');
            }

            $snapshot = [
                'member_id' => $member->id,
                'user_id' => $member->user_id,
                'role_code' => $member->role_code,
                'team_role' => $member->team_role,
                'position_code' => $member->position_code,
                'confirmation_status' => $member->confirmation_status,
            ];

            $member->delete();

            $this->audit(
                team: $team,
                action: 'member_removed',
                userId: $snapshot['user_id'],
                performedByUserId: $performedBy->id,
                oldValue: $snapshot,
            );

            return $this->refreshTeamState($team->fresh());
        });
    }
    
    public function submitApplication(EventTeam $team, User $submittedBy, bool $allowIncomplete = false, ?string $paymentMethod = null): EventTeamApplication
    {
        $application = DB::transaction(function () use ($team, $submittedBy, $allowIncomplete) {
            $team = $team->fresh(['members.user', 'event.tournamentSetting', 'event.gameSettings']);

            if (!$allowIncomplete) {
                if (!$team->is_complete || $team->status !== 'ready') {
                    throw new DomainException('Команда ещё не готова к подаче заявки.');
                }
            } else {
                $eventSettings = \App\Models\EventTournamentSetting::where('event_id', $team->event_id)->first();
                if (!($eventSettings?->allow_incomplete_application)) {
                    throw new DomainException('Досрочная подача заявки на этом турнире не разрешена организатором.');
                }
                // Early submit: достаточно капитана
                $hasCaptain = (bool) $team->captain_user_id;
                if (!$hasCaptain) {
                    throw new DomainException('Для подачи заявки нужен капитан команды.');
                }
            }

            // === Проверка соответствия УЖЕ добавленных игроков требованиям мероприятия ===
            $eligibility = app(MemberEligibilityService::class);
            $issues = $eligibility->checkTeamMembers($team);
            if (!empty($issues)) {
                throw new DomainException('Не соответствует требованиям мероприятия: ' . implode('; ', $issues));
            }

            // === Гендерные ограничения команды (mixed_5050 / mixed_limited / max_rating_sum) ===
            // При early-submit пропускаем строгие правила состава, проверяем только лимиты на игрока (already in eligibility)
            if (!$allowIncomplete) {
                $this->validateTeamGender($team);
            }

            $existing = EventTeamApplication::query()
                ->where('event_team_id', $team->id)
                ->first();

            if ($existing) {
                throw new DomainException('Заявка уже существует.');
            }

            $settings = \App\Models\EventTournamentSetting::where('event_id', $team->event_id)->first();
            $isAutoApproval = ($settings->application_mode ?? 'manual') === 'auto';

            if ($allowIncomplete) {
                $applicationStatus = 'incomplete';
                $teamStatus = 'pending_members';
                $decisionComment = null;
            } else {
                $applicationStatus = $isAutoApproval ? 'approved' : 'pending';
                $teamStatus = $isAutoApproval ? 'submitted' : 'pending';
                $decisionComment = $isAutoApproval ? 'Автоматическое одобрение' : null;
            }

            $application = EventTeamApplication::query()->create([
                'event_id' => $team->event_id,
                'event_team_id' => $team->id,
                'status' => $applicationStatus,
                'submitted_by_user_id' => $submittedBy->id,
                'applied_at' => now(),
                'reviewed_by_user_id' => null,
                'reviewed_at' => (!$allowIncomplete && $isAutoApproval) ? now() : null,
                'rejection_reason' => null,
                'decision_comment' => $decisionComment,
                'meta' => $allowIncomplete ? ['allow_incomplete' => true] : null,
            ]);

            $team->update([
                'status' => $teamStatus,
            ]);

            $this->audit(
                team: $team,
                action: $allowIncomplete ? 'application_submitted_incomplete' : 'application_submitted',
                performedByUserId: $submittedBy->id,
                newValue: [
                    'application_id' => $application->id,
                    'status' => $applicationStatus,
                ],
            );

            return $application;
        });

        // Платежи за участие (если турнир платный) — способ, выбранный капитаном при подаче заявки
        app(TournamentPaymentService::class)->ensurePayments($team->fresh(), $paymentMethod);

        // Уведомление организатору (после коммита транзакции).
        // - 'pending'    — обычная заявка с полным составом, ждёт одобрения
        // - 'incomplete' — early-submit: команда ещё доукомплектовывается
        if (in_array($application->status, ['pending', 'incomplete'], true)) {
            try {
                $event = $team->event ?: $team->event()->first();
                $organizerId = (int) $event->organizer_id;
                $setupUrl = route('tournament.setup', $event);

                $isIncomplete = $application->status === 'incomplete';
                $type = $isIncomplete ? 'tournament_application_incomplete' : 'tournament_application_received';
                $title = $isIncomplete
                    ? __('events.tapp_incomplete_title')
                    : __('events.tapp_received_title');
                $body = $isIncomplete
                    ? __('events.tapp_incomplete_body', ['team' => $team->name, 'event' => $event->title])
                    : __('events.tapp_received_body', ['team' => $team->name, 'event' => $event->title]);

                app(\App\Services\UserNotificationService::class)->create(
                    userId: $organizerId,
                    type: $type,
                    title: $title,
                    body: $body . "\n\n" . __('events.tapp_action_open', ['url' => $setupUrl]),
                    payload: [
                        'event_id' => $event->id,
                        'team_id' => $team->id,
                        'application_id' => $application->id,
                        'team_name' => $team->name,
                        'event_title' => $event->title,
                        'button_text' => __('events.tapp_btn_manage'),
                        'button_url' => $setupUrl,
                    ],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $application;
    }

    /**
     * Отзыв заявки капитаном или админом.
     * Доступно для статусов 'incomplete' и 'pending'.
     */
    public function revokeApplication(EventTeam $team, User $byUser): void
    {
        DB::transaction(function () use ($team, $byUser) {
            $application = EventTeamApplication::query()
                ->where('event_team_id', $team->id)
                ->lockForUpdate()
                ->first();

            if (!$application) {
                throw new DomainException('Заявка не найдена.');
            }

            $isCaptain = (int) $team->captain_user_id === (int) $byUser->id;
            $isAdmin = ($byUser->role ?? null) === 'admin';

            if (!$isCaptain && !$isAdmin) {
                throw new DomainException('Отозвать заявку может только капитан команды.');
            }

            if (!in_array($application->status, ['incomplete', 'pending'], true)) {
                throw new DomainException('Можно отозвать только активную заявку (ожидающую решения).');
            }

            $application->delete();

            // Возвращаем команду в одно из состояний до подачи заявки
            $check = $this->checkRequirements($team->fresh(['members.user']));
            $newStatus = $check['valid']
                ? 'ready'
                : ($check['has_pending_members'] ? 'pending_members' : 'draft');
            $team->update(['status' => $newStatus]);

            $this->audit(
                team: $team,
                action: 'application_revoked',
                performedByUserId: $byUser->id,
                newValue: ['team_status' => $newStatus],
            );
        });
    }

    public function refreshTeamState(EventTeam $team): EventTeam
    {
        $team->loadMissing(['event.tournamentSetting', 'members.user']);

        $check = $this->checkRequirements($team);

        $nextStatus = $team->status;

        if ($team->status === 'draft' || $team->status === 'pending_members' || $team->status === 'ready') {
            if ($check['valid']) {
                $nextStatus = 'ready';
            } else {
                $nextStatus = $check['has_pending_members'] ? 'pending_members' : 'draft';
            }
        }

        $team->update([
            'is_complete' => $check['valid'],
            'status' => $nextStatus,
            'last_checked_at' => now(),
        ]);

        $settings = $this->getSettings($team->event);

        // Auto-submit при сборе ready-команды (если включено в настройках)
        if (
            $settings?->auto_submit_when_ready &&
            $team->fresh()->status === 'ready' &&
            !$team->application()->exists()
        ) {
            $this->submitApplication($team->fresh(), $team->captain);
        }

        // Auto-submit early: оба флага включены, application нет, есть капитан →
        // подаём «неполную» заявку автоматически. Если состав потом соберётся —
        // promoteIncompleteApplication сама переведёт в pending/approved.
        // Пропускаем для approved/submitted/rejected — органайзер уже принял решение.
        if (
            $settings?->auto_submit_when_ready &&
            $settings?->allow_incomplete_application &&
            !$team->fresh()->application()->exists() &&
            $team->captain_user_id &&
            !in_array($team->status, ['approved', 'submitted', 'rejected'], true)
        ) {
            try {
                $this->submitApplication($team->fresh(), $team->captain, true);
            } catch (DomainException $e) {
                // Eligibility issues / другие — оставляем команду в текущем статусе
            }
        }

        // Auto-promotion: если есть incomplete-заявка и команда стала valid →
        // переводим заявку в pending/approved (зависит от application_mode)
        if ($check['valid']) {
            $existingApp = EventTeamApplication::query()
                ->where('event_team_id', $team->id)
                ->where('status', 'incomplete')
                ->first();
            if ($existingApp) {
                $this->promoteIncompleteApplication($team->fresh(), $existingApp);
            }
        }

        return $team->fresh(['members.user', 'application', 'event.tournamentSetting']);
    }

    /**
     * Переводит incomplete-заявку в активное состояние, когда команда укомплектована.
     */
    private function promoteIncompleteApplication(EventTeam $team, EventTeamApplication $application): void
    {
        // Финальная проверка eligibility / gender
        $eligibility = app(MemberEligibilityService::class);
        $issues = $eligibility->checkTeamMembers($team);
        if (!empty($issues)) {
            return; // нельзя promote, оставляем incomplete
        }
        try {
            $this->validateTeamGender($team);
        } catch (DomainException $e) {
            return;
        }

        $settings = \App\Models\EventTournamentSetting::where('event_id', $team->event_id)->first();
        $isAutoApproval = ($settings->application_mode ?? 'manual') === 'auto';

        $newAppStatus = $isAutoApproval ? 'approved' : 'pending';
        $newTeamStatus = $isAutoApproval ? 'submitted' : 'pending';

        DB::transaction(function () use ($team, $application, $newAppStatus, $newTeamStatus, $isAutoApproval) {
            $application->update([
                'status' => $newAppStatus,
                'reviewed_at' => $isAutoApproval ? now() : null,
                'decision_comment' => $isAutoApproval ? 'Автоматическое одобрение после доукомплектования' : null,
            ]);
            $team->update(['status' => $newTeamStatus]);

            $this->audit(
                team: $team,
                action: 'application_completed',
                newValue: ['application_id' => $application->id, 'status' => $newAppStatus],
            );
        });

        // Уведомление организатору в manual-режиме
        if (!$isAutoApproval) {
            try {
                $event = $team->event ?: $team->event()->first();
                $setupUrl = route('tournament.setup', $event);
                app(\App\Services\UserNotificationService::class)->create(
                    userId: (int) $event->organizer_id,
                    type: 'tournament_application_completed',
                    title: __('events.tapp_completed_title'),
                    body: __('events.tapp_completed_body', ['team' => $team->name, 'event' => $event->title])
                        . "\n\n" . __('events.tapp_action_open', ['url' => $setupUrl]),
                    payload: [
                        'event_id' => $event->id,
                        'team_id' => $team->id,
                        'application_id' => $application->id,
                        'team_name' => $team->name,
                        'event_title' => $event->title,
                        'button_text' => __('events.tapp_btn_manage'),
                        'button_url' => $setupUrl,
                    ],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    public function checkRequirements(EventTeam $team): array
    {
        $team->loadMissing(['event.tournamentSetting', 'members.user']);
    
        $settings = $this->getSettings($team->event);
        $limits = $this->getTeamLimits($team);
    
        $members = $team->members;
        $confirmed = $members->where('confirmation_status', 'confirmed');
        $pending = $members->whereIn('confirmation_status', ['invited', 'joined']);
    
        $reserves = $confirmed->where('team_role', 'reserve');
        $players = $confirmed->where('team_role', 'player');
        $captain = $confirmed->firstWhere('team_role', 'captain');
        $captainOnBench = $captain && $this->isCaptainOnBench($captain);
        $fieldConfirmed = $confirmed->filter(fn ($m) => $this->isOnField($m));
    
        $issues = [];
    
        if ($this->isRolesPair($team)) {
            // Пара «По амплуа»: ровно Блокирующий + Защитник
            foreach ($this->getPositionCapacity($team) as $position => $info) {
                $currentCount = $fieldConfirmed->where('position_code', $position)->count();

                if ($currentCount < (int) $info['max']) {
                    $issues[] = "В паре нужен игрок на амплуа «{$info['label']}»";
                }
            }
        }

        if ($team->team_kind === 'classic_team') {
            $scheme = $this->resolveScheme($event ?? $team->event, $settings);
            $requiredPositions = (array) config("volleyball.classic.{$scheme}.positions", []);
    
            foreach ($requiredPositions as $position => $requiredCount) {
                $currentCount = $fieldConfirmed->where('position_code', $position)->count();
    
                if ($currentCount < (int) $requiredCount) {
                    $issues[] = "Недостаточно {$this->positionLabel($position)}: {$currentCount} из {$requiredCount}";
                }
            }
    
            if ($this->requiresLibero($settings, $scheme)) {
                $hasLibero = $fieldConfirmed->contains('position_code', 'libero');
                if (!$hasLibero) {
                    $issues[] = 'В составе отсутствует либеро';
                }
            }
        }
    
        $reserveCount = $reserves->count() + ($captainOnBench ? 1 : 0);
        if ($reserveCount > (int) $limits['reserve_max']) {
            $issues[] = "Слишком много запасных: {$reserveCount} из {$limits['reserve_max']}";
        }
    
        $totalConfirmed = $confirmed->count();
        if ($totalConfirmed > (int) $limits['total_max']) {
            $issues[] = "Слишком много игроков: {$totalConfirmed} из {$limits['total_max']}";
        }
    
        $playersCount = $players->count() + ($captain && !$captainOnBench ? 1 : 0);
        if ($playersCount < (int) $limits['min_players']) {
            $issues[] = "Недостаточно основных игроков: {$playersCount} из {$limits['min_players']}";
        }
    
        if (!$captain) {
            $issues[] = 'В команде должен быть капитан';
        }
    
        // Лимит суммы рейтингов пары: сумма ЗАЯВЛЕННЫХ рейтингов (upperRating, решение 16.12: не «надёжная сила»; подросток без подтверждения — 3.49)
        // Прежнее описание: сумма effectiveRating подтверждённых игроков по направлению мероприятия
        // (подросток без подтверждения — 3.49). Игрок без рейтинга в сумму не входит.
        if (self::MAX_RATING_SUM_ENABLED && $team->team_kind === 'beach_pair' && $settings?->max_rating_sum !== null && $settings?->max_rating_sum !== '') {
            $totalRating = self::pairRatingSum($confirmed);
            $limitRating = round((float) $settings->max_rating_sum, 2);

            if ($totalRating > $limitRating) {
                $issues[] = 'Сумма рейтингов (' . number_format($totalRating, 2, '.', '') . ') превышает лимит (' . number_format($limitRating, 2, '.', '') . ')';
            }
        }
    
        return [
            'valid' => count($issues) === 0,
            'issues' => $issues,
            'confirmed_count' => $totalConfirmed,
            'players_count' => $playersCount,
            'reserve_count' => $reserveCount,
            'pending_count' => $pending->count(),
            'has_pending_members' => $pending->count() > 0,
            'limits' => $limits,
        ];
    }
    
    public function getTeamLimits(EventTeam $team): array
    {
        $settings = $this->getSettings($team->event);
    
        $scheme = $settings?->getGameScheme()
            ?? ($team->team_kind === 'beach_pair' ? '2x2' : $this->resolveScheme($team->event, $settings));
    
        if ($team->team_kind === 'beach_pair') {
            $base = match ($scheme) {
                '2x2' => ['min_players' => 2, 'reserve_max' => 0, 'total_max' => 2],
                '3x3' => ['min_players' => 3, 'reserve_max' => 2, 'total_max' => 5],
                '4x4' => ['min_players' => 4, 'reserve_max' => 3, 'total_max' => 7],
                default => ['min_players' => 2, 'reserve_max' => 0, 'total_max' => 2],
            };
        } else {
            $base = match ($scheme) {
                '4x4' => ['min_players' => 4, 'reserve_max' => 3, 'total_max' => 7],
                '4x2' => ['min_players' => 6, 'reserve_max' => 4, 'total_max' => 10],
                '5x1' => ['min_players' => 6, 'reserve_max' => 4, 'total_max' => 10],
                '5x1_libero' => ['min_players' => 7, 'reserve_max' => 4, 'total_max' => 11],
                default => ['min_players' => 6, 'reserve_max' => 4, 'total_max' => 10],
            };
        }
    
        if ($settings) {
            if (!is_null($settings->team_size_min)) {
                $base['min_players'] = (int) $settings->team_size_min;
            }
    
            if (!is_null($settings->getReserveMax())) {
                $base['reserve_max'] = (int) $settings->getReserveMax();
            }
    
            if (!is_null($settings->getTotalMax())) {
                $base['total_max'] = (int) $settings->getTotalMax();
            } elseif (!is_null($settings->team_size_max)) {
                $base['total_max'] = (int) $settings->team_size_max;
            }
        }
    
        return $base;
    }
    
    /**
     * Схема классики: из настроек турнира, а для обычной командной игры
     * (без event_tournament_settings) — из event_game_settings (5x1 + with_libero → 5x1_libero).
     */
    private function resolveScheme(Event $event, ?EventTournamentSetting $settings): string
    {
        return MatchSchemeProfile::resolveScheme($event, $settings);
    }

    private function requiresLibero(?EventTournamentSetting $settings, string $scheme): bool
    {
        return MatchSchemeProfile::requiresLibero($settings, $scheme);
    }

    private function getSettings(Event $event): ?EventTournamentSetting
    {
        return $event->relationLoaded('tournamentSetting')
            ? $event->tournamentSetting
            : $event->tournamentSetting()->first();
    }

    private function resolveTeamKindFromSettings(?EventTournamentSetting $settings, string $direction = 'classic'): string
    {
        return match ($settings?->registration_mode) {
            'team_beach' => 'beach_pair',
            'tournament_individual' => $direction === 'beach' ? 'beach_pair' : 'classic_team',
            default => 'classic_team',
        };
    }

    private function generateInviteCode(): string
    {
        do {
            $code = Str::upper(Str::random(10));
        } while (EventTeam::query()->where('invite_code', $code)->exists());

        return $code;
    }

    private function audit(
        EventTeam $team,
        string $action,
        ?int $userId = null,
        ?int $performedByUserId = null,
        ?array $oldValue = null,
        ?array $newValue = null,
        ?array $meta = null
    ): void {
        EventTeamMemberAudit::query()->create([
            'event_team_id' => $team->id,
            'user_id' => $userId,
            'action' => $action,
            'performed_by_user_id' => $performedByUserId,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }

    /**
     * Проверяет, что все члены команды соответствуют требованиям по уровню турнира.
     */
    private function validateTeamMembersLevel(EventTeam $team): void
    {
        $event = $team->event;
        if (!$event) return;

        $direction = $event->direction ?? 'classic';

        [$lvMin, $lvMax] = \App\Services\RatingRangeService::bounds(null, $event, $direction === 'beach' ? 'beach' : 'classic');

        // Если ограничений нет — пропускаем
        if (!\App\Services\RatingRangeService::hasLimit($lvMin, $lvMax)) return;

        $members = $team->members()
            ->whereIn('confirmation_status', ['confirmed', 'self'])
            ->with('user')
            ->get();

        $violations = [];

        foreach ($members as $member) {
            $user = $member->user;
            if (!$user) continue;

            $rrSt = \App\Services\RatingRangeService::check($user, $direction === 'beach' ? 'beach' : 'classic', $lvMin, $lvMax);

            // Если у игрока нет рейтинга — пропускаем (как раньше для «нет уровня»)
            $tooLow  = in_array($rrSt, [\App\Services\RatingRangeService::TOO_LOW, \App\Services\RatingRangeService::PENDING], true);
            $tooHigh = $rrSt === \App\Services\RatingRangeService::TOO_HIGH;

            if ($tooLow || $tooHigh) {
                $name = trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? ''));
                if ($name === '') $name = $user->name ?: "Игрок #{$user->id}";
                $violations[] = $name;
            }
        }

        if (!empty($violations)) {
            $captain = $team->captain;
            $captainName = trim(($captain->last_name ?? '') . ' ' . ($captain->first_name ?? ''));
            if ($captainName === '') $captainName = $captain->name ?? 'Капитан';

            $playersList = implode(', ', $violations);

            throw new DomainException(
                "Уважаемый {$captainName}, участник(и): {$playersList} не соответствуют требованиям по уровню! "
                . "Свяжитесь с организатором или замените игроков."
            );
        }
    }


    /**
     * Игрок покидает команду (сам). Рефанд если per_player.
     * Для beach_pair: если капитан уходит — передаёт капитанство второму игроку.
     */
    public function leaveTeam(EventTeam $team, int $userId): void
    {
        $member = $team->members()->where('user_id', $userId)->first();
        if (!$member) {
            throw new DomainException('Вы не состоите в этой команде.');
        }

        // Проверяем дедлайн самостоятельного выхода
        $occurrence = $team->occurrence;
        $cancelUntil = $occurrence?->effectiveCancelSelfUntil();
        if ($cancelUntil && now('UTC')->greaterThan($cancelUntil)) {
            throw new DomainException('Срок самостоятельного выхода из команды истёк. Обратитесь к организатору.');
        }

        $isCaptain = (int) $team->captain_user_id === $userId;
        $event = $team->event;

        if ($isCaptain) {
            if ($team->team_kind !== 'beach_pair') {
                throw new DomainException('Капитан не может покинуть команду. Используйте «Расформировать команду».');
            }

            // Beach pair: передаём капитанство второму подтверждённому игроку
            $newCaptainMember = $team->members()
                ->where('user_id', '!=', $userId)
                ->where('confirmation_status', 'confirmed')
                ->orderBy('position_order')
                ->first();

            if (!$newCaptainMember) {
                // Нет другого участника — расформировываем
                $this->disbandTeam($team, $userId);
                return;
            }

            // Если у партнёра уже есть своя команда на этом турнире — расформировываем,
            // иначе он окажется в двух командах одновременно
            $partnerHasOtherTeam = EventTeam::query()
                ->where('id', '!=', $team->id)
                ->where('event_id', $team->event_id)
                ->where('occurrence_id', $team->occurrence_id)
                ->whereHas('members', fn ($q) => $q->where('user_id', $newCaptainMember->user_id))
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->exists();

            if ($partnerHasOtherTeam) {
                $this->disbandTeam($team, $userId);
                return;
            }

            DB::transaction(function () use ($team, $member, $newCaptainMember, $event, $userId) {
                $this->refundForMember($member, $event);
                $member->delete();

                $team->update(['captain_user_id' => $newCaptainMember->user_id]);
                $newCaptainMember->update([
                    'role_code' => 'captain',
                    'team_role' => 'captain',
                ]);

                $this->audit($team, 'captain_transferred', $newCaptainMember->user_id, $userId, [], [
                    'reason' => 'previous_captain_left',
                    'new_captain_user_id' => $newCaptainMember->user_id,
                ]);

                $this->suspendApplicationIfNeeded($team);
                $this->recheckTeamCompleteness($team);

                $this->notifyUser(
                    userId: (int) $newCaptainMember->user_id,
                    type: 'team_captain_transferred',
                    title: 'Вы стали капитаном',
                    body: "Капитан покинул пару «{$team->name}». Теперь вы капитан.",
                    payload: ['team_id' => $team->id, 'event_id' => $event->id],
                );
            });

            return;
        }

        // Обычный участник покидает команду
        DB::transaction(function () use ($team, $member, $event) {
            $this->refundForMember($member, $event);
            $member->delete();

            $this->suspendApplicationIfNeeded($team);
            $this->recheckTeamCompleteness($team);

            $this->notifyUser(
                userId: (int) $team->captain_user_id,
                type: 'team_member_left',
                title: 'Игрок покинул команду',
                body: "Игрок покинул команду «{$team->name}».",
                payload: ['team_id' => $team->id, 'event_id' => $event->id],
            );
        });
    }

    /**
     * Капитан вручную передаёт капитанство подтверждённому участнику команды.
     */
    public function transferCaptain(EventTeam $team, int $newCaptainUserId, int $performedByUserId): void
    {
        if ((int) $team->captain_user_id !== $performedByUserId) {
            throw new DomainException('Передать капитанство может только текущий капитан.');
        }

        if ($newCaptainUserId === $performedByUserId) {
            throw new DomainException('Вы уже являетесь капитаном.');
        }

        $newCaptainMember = $team->members()
            ->where('user_id', $newCaptainUserId)
            ->where('confirmation_status', 'confirmed')
            ->first();

        if (!$newCaptainMember) {
            throw new DomainException('Игрок не найден в составе или не подтверждён.');
        }

        $oldCaptainMember = $team->members()
            ->where('user_id', $performedByUserId)
            ->first();

        DB::transaction(function () use ($team, $newCaptainMember, $oldCaptainMember, $newCaptainUserId, $performedByUserId) {
            $team->update(['captain_user_id' => $newCaptainUserId]);

            $newCaptainMember->update([
                'role_code' => 'captain',
                'team_role' => 'captain',
            ]);

            if ($oldCaptainMember) {
                $oldCaptainMember->update([
                    'role_code' => 'player',
                    'team_role' => 'player',
                ]);
            }

            $this->audit($team, 'captain_transferred', $newCaptainUserId, $performedByUserId, [], [
                'reason' => 'manual_transfer',
                'new_captain_user_id' => $newCaptainUserId,
            ]);

            $this->notifyUser(
                userId: $newCaptainUserId,
                type: 'team_captain_transferred',
                title: 'Вы стали капитаном',
                body: "Вам передано капитанство в команде «{$team->name}».",
                payload: ['team_id' => $team->id, 'event_id' => $team->event_id],
            );
        });
    }

    /**
     * Запрос игрока на вступление в пару (beach_pair с вакантным местом).
     */
    public function joinRequest(EventTeam $team, User $user): EventTeamMember
    {
        if ($team->team_kind !== 'beach_pair') {
            throw new DomainException('Запросы на вступление доступны только для пляжных пар.');
        }

        $confirmedCount = $team->members()->where('confirmation_status', 'confirmed')->count();
        if ($confirmedCount >= 2) {
            throw new DomainException('В паре нет свободного места.');
        }

        // Проверяем дедлайн
        $occurrence = $team->occurrence;
        $cancelUntil = $occurrence?->effectiveCancelSelfUntil();
        if ($cancelUntil && now('UTC')->greaterThan($cancelUntil)) {
            throw new DomainException('Срок подачи заявок на вступление в пару истёк.');
        }

        // Не должен уже быть в этой команде
        $alreadyHere = $team->members()
            ->where('user_id', $user->id)
            ->whereIn('confirmation_status', ['confirmed', 'joined', 'requested'])
            ->exists();
        if ($alreadyHere) {
            throw new DomainException('Вы уже подали заявку или состоите в этой паре.');
        }

        // Соответствие игрока требованиям мероприятия
        $event = $team->event ?: $team->event()->first();
        if ($event) {
            $issues = app(MemberEligibilityService::class)->checkMember($user, $event);
            if (!empty($issues)) {
                throw new DomainException('Вы не соответствуете требованиям мероприятия: ' . implode('; ', $issues));
            }
        }

        // Не должен быть в другой активной команде на этот конкретный тур
        $alreadyInTeam = EventTeamMember::whereHas('team', function ($q) use ($team) {
            $q->where('event_id', $team->event_id)
              ->where('occurrence_id', $team->occurrence_id)
              ->where('id', '!=', $team->id)
              ->whereIn('status', ['ready', 'pending_members', 'submitted', 'confirmed', 'approved']);
        })
        ->where('user_id', $user->id)
        ->whereIn('confirmation_status', ['confirmed', 'joined'])
        ->exists();

        if ($alreadyInTeam) {
            throw new DomainException('Вы уже состоите в другой команде на это мероприятие.');
        }

        // Пара «По амплуа»: у запрашивающего остаётся единственное амплуа — противоположное уже занятому в паре
        $requestPosition = null;
        if ($this->isRolesPair($team)) {
            $taken = EventTeamMember::query()
                ->where('event_team_id', $team->id)
                ->whereIn('confirmation_status', ['invited', 'joined', 'confirmed', 'requested'])
                ->pluck('position_code')->filter()->all();
            $free = array_values(array_diff(array_keys($this->getPositionCapacity($team)), $taken));
            if (!$free) {
                throw new DomainException('В паре уже нет свободного амплуа.');
            }
            $requestPosition = $free[0];
        }

        return DB::transaction(function () use ($team, $user, $requestPosition) {
            $member = EventTeamMember::create([
                'event_team_id' => $team->id,
                'user_id' => $user->id,
                'role_code' => $requestPosition ?? 'player',
                'team_role' => 'player',
                'position_code' => $requestPosition,
                'confirmation_status' => 'requested',
                'position_order' => 2,
                'invited_by_user_id' => $user->id,
                'joined_at' => now(),
                'meta' => null,
            ]);

            $this->audit($team, 'join_requested', $user->id, $user->id, [], [
                'confirmation_status' => 'requested',
            ]);

            $memberName = trim(($user->last_name ?? '') . ' ' . ($user->first_name ?? '')) ?: $user->name;

            $isPair = (string) $team->team_kind === 'beach_pair';
            $teamUrl = route('tournamentTeams.show', [$team->event_id, $team->id]);
            $title = __($isPair ? 'events.tjr_title_pair' : 'events.tjr_title_team');
            $bodyMain = __(
                $isPair ? 'events.tjr_body_pair' : 'events.tjr_body_team',
                ['name' => $memberName, 'team' => $team->name]
            );
            $bodyAction = __('events.tjr_body_action', ['url' => $teamUrl]);

            $this->notifyUser(
                userId: (int) $team->captain_user_id,
                type: 'team_join_request',
                title: $title,
                body: $bodyMain . "\n\n" . $bodyAction,
                payload: [
                    'team_id'     => $team->id,
                    'event_id'    => $team->event_id,
                    'team_url'    => $teamUrl,
                    'button_text' => __('events.tjr_btn_open_team'),
                    'button_url'  => $teamUrl,
                ],
            );

            return $member;
        });
    }

    /**
     * Приостанавливает заявку команды на турнир если команда стала неполной.
     */
    private function suspendApplicationIfNeeded(EventTeam $team): void
    {
        EventTeamApplication::where('event_team_id', $team->id)
            ->whereIn('status', ['pending', 'approved'])
            ->update(['status' => 'incomplete']);
    }

    /**
     * Универсальный хелпер для отправки уведомлений.
     */
    private function notifyUser(int $userId, string $type, string $title, string $body, array $payload = []): void
    {
        try {
            app(\App\Services\UserNotificationService::class)->create(
                userId: $userId,
                type: $type,
                title: $title,
                body: $body,
                payload: $payload,
                channels: ['in_app', 'telegram', 'vk', 'max']
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Капитан расформировывает команду. Рефанд всем.
     */
    public function disbandTeam(EventTeam $team, int $captainUserId, bool $force = false): void
    {
        if (!$force && (int) $team->captain_user_id !== $captainUserId) {
            throw new DomainException('Только капитан может расформировать команду.');
        }

        $event = $team->event;
        $members = $team->members()->with('user')->get();
        $teamName = $team->name;
        $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;

        // Рефанд
        $this->refundForTeam($team, $event);

        // Удаляем заявку
        \App\Models\EventTeamApplication::where('event_team_id', $team->id)->delete();
        // Удаляем приглашения
        \App\Models\EventTeamInvite::where('event_team_id', $team->id)->delete();
        // Удаляем членов
        $team->members()->delete();

        // Запоминаем данные для продвижения резерва ДО удаления команды
        $wasMainSlot = $team->reserve_position === null && !$event->season_id && $occurrenceId !== null;
        $disbandedEventId = $event->id;
        $disbandedOccId   = $occurrenceId ?? (int) $team->occurrence_id;

        // Удаляем команду
        $team->delete();

        // Продвигаем резерв если освободился основной слот
        if ($wasMainSlot && $disbandedOccId) {
            $this->fillFromEventReserve($disbandedEventId, $disbandedOccId);
        }

        // Уведомляем всех участников
        foreach ($members as $m) {
            if ((int) $m->user_id === $captainUserId) continue;
            try {
                app(\App\Services\UserNotificationService::class)->create(
                    userId: (int) $m->user_id,
                    type: 'team_disbanded',
                    title: 'Команда расформирована',
                    body: "Команда «{$teamName}» была расформирована капитаном.",
                    payload: ['event_id' => $event->id],
                    channels: ['in_app', 'telegram', 'vk', 'max']
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Рефанд для одного участника (per_player mode).
     */
    private function refundForMember(\App\Models\EventTeamMember $member, \App\Models\Event $event): void
    {
        $payment = \App\Models\Payment::where('team_member_id', $member->id)
            ->whereIn('status', ['paid', 'confirmed'])
            ->first();

        if (!$payment) return;

        $paymentService = app(\App\Services\PaymentService::class);
        $refundAmount = $paymentService->calculateRefundAmount($payment, $event);

        if ($refundAmount > 0) {
            $paymentService->refund($payment, 'player_left_team', $refundAmount);
        }
    }

    /**
     * Рефанд для всей команды (team mode → капитану, per_player → каждому).
     */
    private function refundForTeam(EventTeam $team, \App\Models\Event $event): void
    {
        $settings = $event->tournamentSetting;
        $mode = $settings?->paymentMode() ?? 'team';

        if ($mode === 'per_player') {
            // Каждому участнику
            $members = $team->members()->get();
            foreach ($members as $m) {
                $this->refundForMember($m, $event);
            }
        } else {
            // Капитану за всю команду
            $payment = \App\Models\Payment::where('team_id', $team->id)
                ->whereIn('status', ['paid', 'confirmed'])
                ->first();

            if (!$payment) return;

            $paymentService = app(\App\Services\PaymentService::class);
            $refundAmount = $paymentService->calculateRefundAmount($payment, $event);

            if ($refundAmount > 0) {
                $paymentService->refund($payment, 'team_disbanded', $refundAmount);
            }
        }
    }

    /**
     * Пересчитать готовность команды после ухода игрока.
     */
    private function recheckTeamCompleteness(EventTeam $team): void
    {
        $team->refresh();
        $confirmedCount = $team->members()
            ->where('confirmation_status', 'confirmed')
            ->count();

        $settings = $team->event->tournamentSetting;
        $minPlayers = $settings?->team_size_min ?? 2;

        $team->update([
            'is_complete' => $confirmedCount >= $minPlayers,
        ]);
    }

    /**
     * Живая проверка укомплектованности — НЕ полагаться на закэшированный
     * is_complete (пересчитывается только в паре мест, может быть stale
     * после sync/ручного добавления, см. report/roster-gate-recon.md).
     */
    public function isRosterComplete(EventTeam $team): bool
    {
        $minPlayers = (int) ($team->event->tournamentSetting?->team_size_min ?? 2);

        return $team->confirmedMembers()->count() >= $minPlayers;
    }

    /**
     * Дивизион, к которому принадлежит КОНКРЕТНЫЙ тур (occurrence) — не первый
     * дивизион сезона события. $event->season->leagues()->first() возвращает
     * дивизион ПЕРВОГО сезона события даже если сам occurrence из другого
     * сезона/раунда серии (см. report/roster-gate-recon.md, риск отмечен и в
     * CLAUDE.md). Единственный надёжный путь — через привязку тура к раунду.
     */
    public function resolveLeagueId(Event $event, ?int $occurrenceId): ?int
    {
        if ($occurrenceId) {
            $seasonEvent = TournamentSeasonEvent::where('occurrence_id', $occurrenceId)->first();
            if ($seasonEvent?->league_id) {
                return $seasonEvent->league_id;
            }
        }

        return $event->season?->leagues()->first()?->id;
    }

    /**
     * Исключить из коллекции команд те, что числятся в РЕЗЕРВЕ дивизиона
     * этого тура. Несезонные турниры (season_id пуст) — коллекция без
     * изменений, у них нет лиги/резерва в принципе.
     *
     * @param  \Illuminate\Support\Collection<int, EventTeam>  $teams
     * @return \Illuminate\Support\Collection<int, EventTeam>
     */
    public function excludeLeagueReserve(\Illuminate\Support\Collection $teams, Event $event, ?int $occurrenceId): \Illuminate\Support\Collection
    {
        if (!$event->season_id) {
            return $teams;
        }

        $leagueId = $this->resolveLeagueId($event, $occurrenceId);
        if (!$leagueId) {
            return $teams;
        }

        $reserveTeamIds = TournamentLeagueTeam::where('league_id', $leagueId)
            ->where('status', 'reserve')
            ->pluck('team_id')
            ->filter()
            ->toArray();

        if (!$reserveTeamIds) {
            return $teams;
        }

        return $teams->reject(fn($t) => in_array($t->id, $reserveTeamIds, true));
    }


    /**
     * Проверка гендерных ограничений команды.
     */
    /**
     * Список текстовых нарушений гендерной политики турнира текущим составом
     * команды — пустой массив = состав соответствует. Общая логика для строгой
     * проверки при подаче заявки (validateTeamGender(), бросает) и для мягкого
     * предупреждения при добавлении игрока организатором (teamGenderWarnings(),
     * НЕ бросает — по этому пункту турнир прямо просил не блокировать).
     */
    private function teamGenderIssues(EventTeam $team): array
    {
        $event = $team->event;
        $gameSettings = \App\Models\EventGameSetting::where('event_id', $event->id)->first();
        if (!$gameSettings) return [];

        $policy = $gameSettings->gender_policy ?? 'mixed_open';
        if ($policy === 'mixed_open') return [];

        $members = $team->members()
            ->whereIn('confirmation_status', ['confirmed', 'self'])
            ->with('user')
            ->get();

        $males = $members->filter(fn($m) => ($m->user->gender ?? null) === 'm')->count();
        $females = $members->filter(fn($m) => ($m->user->gender ?? null) === 'f')->count();
        $unknown = $members->filter(fn($m) => !in_array($m->user->gender ?? null, ['m', 'f']))->count();
        $total = $members->count();

        if ($unknown > 0) {
            $noGender = $members->filter(fn($m) => !in_array($m->user->gender ?? null, ['m', 'f']))
                ->map(fn($m) => trim(($m->user->last_name ?? '') . ' ' . ($m->user->first_name ?? '')) ?: "Игрок #{$m->user_id}")
                ->implode(', ');
            return ["У следующих игроков не указан пол: {$noGender}. Укажите пол в профиле."];
        }

        switch ($policy) {
            case 'only_male':
                if ($females > 0) {
                    return ['Этот турнир только для мужчин. В команде есть женщины.'];
                }
                break;

            case 'only_female':
                if ($males > 0) {
                    return ['Этот турнир только для женщин. В команде есть мужчины.'];
                }
                break;

            case 'mixed_5050':
                $expectedPerGender = (int) floor($total / 2);
                if ($males !== $expectedPerGender || $females !== $expectedPerGender) {
                    return [
                        "Микс 50/50: нужно {$expectedPerGender}М + {$expectedPerGender}Ж. " .
                        "Сейчас: {$males}М + {$females}Ж."
                    ];
                }
                break;

            case 'mixed_limited':
                $limitedSide = $gameSettings->gender_limited_side ?? 'f';
                $limitedMax = $gameSettings->gender_limited_max ?? 1;
                $count = $limitedSide === 'f' ? $females : $males;
                $label = $limitedSide === 'f' ? 'женщин' : 'мужчин';
                if ($count > $limitedMax) {
                    return ["Ограничение: максимум {$limitedMax} {$label} в команде. Сейчас: {$count}."];
                }
                break;
        }

        return [];
    }

    private function validateTeamGender(EventTeam $team): void
    {
        $issues = $this->teamGenderIssues($team);
        if (!empty($issues)) {
            throw new DomainException($issues[0]);
        }
    }

    /**
     * Мягкая версия validateTeamGender() — НЕ бросает, возвращает issues для
     * флеш-предупреждения. Используется при добавлении игрока организатором
     * (TournamentTeamController::addMemberByOrganizer()/store()) — по явному
     * решению не блокировать сохранение состава из-за гендерного несоответствия
     * на этом шаге, только предупредить.
     */
    public function teamGenderWarnings(EventTeam $team): array
    {
        return $this->teamGenderIssues($team);
    }

    // ──────────────────────────────────────────────────────
    // Канонический подсчёт команд (карточка / дашборд / страница события)
    // ──────────────────────────────────────────────────────

    /**
     * Единый источник правды для "N из M команд" + "K в резерве".
     * Резерв бывает двух видов и они взаимоисключающие для одного occurrence:
     * лиговый (TournamentLeagueTeam.status='reserve', когда у события есть season_id)
     * или событийный (event_teams.reserve_position — лист ожидания сверх tournament_teams_count).
     * Используется в EventRegistrationGuard::buildAvailabilitySnapshot(),
     * events/show/players.blade.php; для OrgDashboardController то же условие
     * продублировано в SQL (см. комментарий у $registeredExpr) — эту сигнатуру
     * менять только синхронно с тем SQL-дублем.
     *
     * @return array{registered: int, reserve: int}
     */
    public function countRegisteredTeams(int $eventId, int $occurrenceId, ?int $seasonId = null): array
    {
        $teamStatuses = ['ready', 'pending', 'pending_members', 'submitted', 'confirmed', 'approved'];

        $allTeamsQ = fn ($q) => $q->where('event_id', $eventId)
            ->where(fn ($q2) => $q2->where('occurrence_id', $occurrenceId)->orWhereNull('occurrence_id'))
            ->whereIn('status', $teamStatuses);

        $leagueReserveTeamIds = collect();
        if ($seasonId) {
            $seasonEvt = TournamentSeasonEvent::where('occurrence_id', $occurrenceId)->first();
            if ($seasonEvt?->league_id) {
                $leagueReserveTeamIds = TournamentLeagueTeam::where('league_id', $seasonEvt->league_id)
                    ->where('status', 'reserve')
                    ->whereNotNull('team_id')
                    ->pluck('team_id');
            }
        }

        $eventReserveTeamIds = !$seasonId
            ? EventTeam::where('event_id', $eventId)
                ->where('occurrence_id', $occurrenceId)
                ->whereNotNull('reserve_position')
                ->pluck('id')
            : collect();

        $registered = EventTeam::where($allTeamsQ)
            ->when($leagueReserveTeamIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $leagueReserveTeamIds))
            ->when($eventReserveTeamIds->isNotEmpty(), fn ($q) => $q->whereNotIn('id', $eventReserveTeamIds))
            ->count();

        $reserve = 0;
        if ($leagueReserveTeamIds->isNotEmpty()) {
            $reserve = EventTeam::where($allTeamsQ)->whereIn('id', $leagueReserveTeamIds)->count();
        } elseif ($eventReserveTeamIds->isNotEmpty()) {
            $reserve = $eventReserveTeamIds->count();
        }

        return ['registered' => $registered, 'reserve' => $reserve];
    }

    // ──────────────────────────────────────────────────────
    // Резерв командного турнира (не-лигового)
    // ──────────────────────────────────────────────────────

    /**
     * Есть ли свободные основные слоты в этом occurrence?
     */
    public function eventTournamentIsFull(Event $event, int $occurrenceId): bool
    {
        $max = (int) ($event->tournament_teams_count ?? 0);
        if ($max <= 0) {
            return false;
        }
        $main = EventTeam::where('event_id', $event->id)
            ->where('occurrence_id', $occurrenceId)
            ->whereNull('reserve_position')
            ->whereIn('status', ['draft', 'ready', 'pending_members', 'submitted', 'confirmed', 'approved'])
            ->count();
        return $main >= $max;
    }

    /**
     * Следующая позиция резерва для этого occurrence.
     */
    private function nextEventReservePosition(int $eventId, int $occurrenceId): int
    {
        $max = EventTeam::where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->whereNotNull('reserve_position')
            ->max('reserve_position');
        return ($max ?? 0) + 1;
    }

    /**
     * Пересчитать reserve_position (1,2,3…) по порядку.
     */
    public function reindexEventReserve(int $eventId, int $occurrenceId): void
    {
        $teams = EventTeam::where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->whereNotNull('reserve_position')
            ->orderBy('reserve_position')
            ->get();

        foreach ($teams as $i => $t) {
            $t->update(['reserve_position' => $i + 1]);
        }
    }

    /**
     * Продвинуть команды из резерва в основной состав если есть слоты.
     */
    public function fillFromEventReserve(int $eventId, int $occurrenceId): void
    {
        $event = Event::find($eventId);
        if (!$event || $event->season_id) {
            return; // Лиговые турниры используют TournamentLeagueService
        }

        $max = (int) ($event->tournament_teams_count ?? 0);
        if ($max <= 0) {
            return;
        }

        $mainCount = EventTeam::where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->whereNull('reserve_position')
            ->whereIn('status', ['draft', 'ready', 'pending_members', 'submitted', 'confirmed', 'approved'])
            ->count();

        $available = $max - $mainCount;
        if ($available <= 0) {
            return;
        }

        // Берём первых N из резерва кому ещё не предложили место
        $candidates = EventTeam::where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->whereNotNull('reserve_position')
            ->whereNull('confirmation_token')
            ->whereIn('status', ['draft', 'submitted', 'reserve'])
            ->orderBy('reserve_position')
            ->limit($available)
            ->get();

        foreach ($candidates as $team) {
            $this->offerEventReserveSpot($team);
        }
    }

    /**
     * Предложить команде место: отправить уведомление + поставить таймер 2ч.
     */
    public function offerEventReserveSpot(EventTeam $team): void
    {
        $token   = Str::random(64);
        $expires = Carbon::now()->addHours(2);

        $team->update([
            'confirmation_token'    => $token,
            'confirmation_expires_at' => $expires,
        ]);

        // Уведомление капитану
        $event     = $team->event;
        $occurrence = $team->occurrence;
        // Ссылки ведут на GET-страницу подтверждения (reserveConfirmShow): reserveConfirm/reserveDecline — POST-only,
        // открытие их по ссылке из уведомления даёт 405. Подтвердить/отказаться можно кнопками на этой странице.
        $confirmUrl = route('tournamentTeams.reserveConfirmShow', ['event' => $event->id, 'team' => $team->id, 'token' => $token]);
        $declineUrl = $confirmUrl;
        $expiresStr = $expires->format('d.m.Y H:i');

        try {
            app(UserNotificationService::class)->create(
                userId:   (int) $team->captain_user_id,
                type:     'team_reserve_spot_offered',
                title:    'Место в турнире для вашей команды!',
                body:     "Для вашей команды «{$team->name}» освободилось место в турнире «{$event->title}». "
                    . "Подтвердите участие до {$expiresStr}. "
                    . "Если не подтвердите — место перейдёт следующей команде.",
                payload:  [
                    'event_id'    => $event->id,
                    'team_id'     => $team->id,
                    'team_name'   => $team->name,
                    'expires_at'  => $expiresStr,
                    'confirm_url' => $confirmUrl,
                    'decline_url' => $declineUrl,
                    'button_text' => 'Подтвердить участие',
                    'button_url'  => $confirmUrl,
                ],
                channels: ['in_app', 'telegram', 'vk', 'max'],
            );
        } catch (\Throwable $e) {
            report($e);
        }

        // Job на истечение через 2 часа + 1 минута (небольшой буфер)
        ExpireEventTeamReserveJob::dispatch($team->id, $token)->delay($expires->addMinute());
    }

    /**
     * Капитан подтверждает место из резерва.
     */
    public function confirmEventReserveSpot(EventTeam $team, string $token): void
    {
        if ($team->confirmation_token !== $token) {
            throw new DomainException('Неверная ссылка подтверждения.');
        }

        if ($team->confirmation_expires_at && $team->confirmation_expires_at->isPast()) {
            throw new DomainException('Время подтверждения истекло.');
        }

        DB::transaction(function () use ($team) {
            $team->update([
                'status'                  => 'approved',
                'reserve_position'        => null,
                'confirmation_token'      => null,
                'confirmation_expires_at' => null,
                'confirmed_at'            => now(),
            ]);
        });
    }

    /**
     * Капитан отказывается или истекает время → перемещаем в конец резерва.
     */
    public function expireEventReserveOffer(EventTeam $team): void
    {
        if ($team->confirmation_token === null) {
            return; // Уже обработано
        }

        $event = $team->event;

        DB::transaction(function () use ($team, $event) {
            $newPos = $this->nextEventReservePosition($event->id, (int) $team->occurrence_id);
            $team->update([
                'confirmation_token'      => null,
                'confirmation_expires_at' => null,
                'reserve_position'        => $newPos,
            ]);
            $this->reindexEventReserve($event->id, (int) $team->occurrence_id);
        });

        // Предлагаем следующей команде
        $this->fillFromEventReserve($event->id, (int) $team->occurrence_id);
    }
}