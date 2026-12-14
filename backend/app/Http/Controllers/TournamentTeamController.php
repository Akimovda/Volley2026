<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventTeam;
use App\Models\EventTeamMember;
use App\Models\EventOccurrence;
use App\Services\TournamentTeamService;
use App\Services\TournamentTeamDistributionService;
use App\Models\EventTournamentSetting;
use App\Services\EventCancellationGuard;
use App\Services\WaitlistService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TournamentTeamController extends Controller
{
    /** Состав команды «кто играет» по умолчанию: капитан или организатор (с помощниками). */
    public function savePlayed(\Illuminate\Http\Request $request, Event $event, EventTeam $team)
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $u = $request->user();
        $ok = $u && ((int) $team->captain_user_id === (int) $u->id || app(\App\Services\EventAccessService::class)->canManageEvent($u, (int) $event->organizer_id));
        abort_unless($ok, 403);
        app(\App\Services\MatchPlayedService::class)->saveTeamDefault((int) $team->id, (array) $request->input('played', []), (int) $u->id);

        return back()->with('success', __('tournaments.played_saved'));
    }

    public function show(Event $event, EventTeam $team, TournamentTeamService $service): View
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $team->load([
            'event.tournamentSetting',
            'occurrence',
            'captain',
            'members.user',
            'application',
            'invites.invitedUser',
            'invites.invitedByUser',
        ]);

        $leagueForSubs         = null;
        $leagueTeamSelf        = null;
        $reserveForSubs        = collect();
        $tourStarted           = false;
        $existingSubstitutions = collect();

        if ($team->occurrence_id) {
            $seasonEvent = \App\Models\TournamentSeasonEvent::where('occurrence_id', $team->occurrence_id)->first();
            if ($seasonEvent?->league_id) {
                $leagueForSubs = \App\Models\TournamentLeague::find($seasonEvent->league_id);
                if ($leagueForSubs) {
                    $leagueTeamSelf = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                        ->where('team_id', $team->id)
                        ->first();
                    // Fallback: пляжные пары могут быть привязаны по user_id капитана
                    if (!$leagueTeamSelf && $team->captain_user_id) {
                        $leagueTeamSelf = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                            ->where('user_id', $team->captain_user_id)
                            ->first();
                    }
                    $reserveForSubs = $leagueForSubs->leagueTeams()
                        ->where('status', 'reserve')
                        ->whereNotNull('user_id')
                        ->with('user:id,first_name,last_name')
                        ->get();
                }
            }
            if ($team->occurrence) {
                $tourStarted = now('UTC')->gte($team->occurrence->starts_at);
            }
            $existingSubstitutions = \App\Models\TeamSubstitution::where('team_id', $team->id)
                ->where('occurrence_id', $team->occurrence_id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->with([
                    'originalPlayer:id,first_name,last_name',
                    'substitutePlayer:id,first_name,last_name',
                ])
                ->get()
                ->keyBy('original_player_id');
        }

        return view('tournaments.teams.show', [
            'event'                 => $event,
            'team'                  => $team,
            'teamRoleOptions'       => $service->getTeamRoleOptions(),
            'positionOptions'       => $service->getAvailablePositionOptions($team),
            'leagueForSubs'         => $leagueForSubs,
            'leagueTeamSelf'        => $leagueTeamSelf,
            'reserveForSubs'        => $reserveForSubs,
            'tourStarted'           => $tourStarted,
            'existingSubstitutions' => $existingSubstitutions,
            'positionBreakdown'     => $service->getPositionBreakdown($team),
            'requirementsCheck'     => $service->checkRequirements($team),
            'positionCapacity'      => $service->getPositionCapacity($team),
        ]);
    }

    public function update(Request $request, Event $event, EventTeam $team): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user = $request->user();
        $isCaptain    = (int) $team->captain_user_id === (int) $user->id;
        $isOrganizer  = (int) $event->organizer_id  === (int) $user->id || $user->isAdmin();
        abort_unless($isCaptain || $isOrganizer, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255',
                Rule::unique('event_teams')->where(function ($q) use ($event, $team) {
                    $q->where('event_id', $event->id);
                    $team->occurrence_id ? $q->where('occurrence_id', $team->occurrence_id) : $q->whereNull('occurrence_id');
                })->ignore($team->id),
            ],
        ]);

        $team->update(['name' => trim($data['name'])]);
        $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

        return redirect()
            ->route('tournamentTeams.show', [$event, $team])
            ->with('success', __('Название команды обновлено'));
    }

    public function store(Request $request, Event $event, TournamentTeamService $service): RedirectResponse
    {
        $occurrenceId = (int) $request->input('occurrence_id', 0);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255',
                \Illuminate\Validation\Rule::unique('event_teams')->where(function ($q) use ($event, $occurrenceId) {
                    $q->where('event_id', $event->id);
                    $occurrenceId > 0 ? $q->where('occurrence_id', $occurrenceId) : $q->whereNull('occurrence_id');
                }),
            ],
            'occurrence_id' => ['nullable', 'integer', 'exists:event_occurrences,id'],
            'team_kind' => ['nullable', 'string', 'in:classic_team,beach_pair'],
            'captain_position_code' => ['nullable', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender'],
            'captain_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'member_user_ids' => ['nullable', 'array'],
            'member_user_ids.*' => ['integer', 'exists:users,id', 'distinct'],
            'from_setup' => ['nullable', 'boolean'],
        ]);

        try {
            if (!empty($data['captain_user_id'])) {
                $captainUser = \App\Models\User::findOrFail($data['captain_user_id']);
            } elseif (($event->registration_mode ?? '') === 'tournament_individual' && !empty($data['member_user_ids'])) {
                // Организатор отметил игроков чекбоксами, но капитана явно не выбрал —
                // капитаном становится первый отмеченный игрок, а НЕ сам организатор
                // (иначе организатор без указания капитана "съедал" одно место в команде).
                $captainUser = \App\Models\User::findOrFail((int) $data['member_user_ids'][0]);
            } else {
                $captainUser = $request->user();
            }

            $occurrence = !empty($data['occurrence_id'])
                ? \App\Models\EventOccurrence::find((int) $data['occurrence_id'])
                : null;

            // Индивидуальная запись: амплуа капитана уже известно из его записи на тур.
            // Форма шлёт его скрытым полем только при выборе капитана в автокомплите;
            // если капитан — первый отмеченный чекбоксом игрок (или поле не заполнилось
            // на клиенте), берём позицию из event_registrations, иначе createTeam()
            // падает с «Для капитана … нужно указать амплуа».
            if (empty($data['captain_position_code'])
                && ($event->registration_mode ?? '') === 'tournament_individual'
                && $occurrence
            ) {
                $regPosition = \App\Models\EventRegistration::where('occurrence_id', $occurrence->id)
                    ->where('user_id', $captainUser->id)
                    ->whereNull('cancelled_at')
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                    ->value('position');
                if (in_array($regPosition, ['setter', 'outside', 'opposite', 'middle', 'libero', 'blocker', 'defender'], true)) {
                    $data['captain_position_code'] = $regPosition;
                }
            }

            $isOrganizerOrAdmin = (int) $event->organizer_id === (int) $request->user()->id
                || $request->user()->isAdmin();

            // Окно регистрации: организатор/админ могут готовить команды заранее,
            // остальные — только пока регистрация открыта (как и при индивидуальной записи).
            if ($occurrence && !$isOrganizerOrAdmin) {
                $windowResult = app(\App\Services\EventRegistrationGuard::class)->check(
                    $captainUser,
                    $occurrence,
                    []
                );
                if (!$windowResult->allowed) {
                    return back()
                        ->withErrors(['team' => $windowResult->firstError() ?? __('Регистрация недоступна.')])
                        ->withInput();
                }
            }

            // Проверка незаполненных полей профиля капитана
            $missingFields = $captainUser->getMissingFieldsForEvent($event, $occurrence);
            if (!empty($missingFields)) {
                $returnTo = route('events.show', array_filter([
                    'event' => (int) $event->id,
                    'occurrence' => $occurrence ? (int) $occurrence->id : null,
                ]));
                $profileUrl = route('profile.complete') . '?' . http_build_query([
                    'missing'   => implode(',', $missingFields),
                    'return_to' => $returnTo,
                ]);
                return redirect($profileUrl);
            }

            // Дополнительные участники — ручное распределение индивидуально записавшихся игроков
            // (только для tournament_individual; для обычных турниров member_user_ids не приходит).
            $additionalMemberIds = array_values(array_diff(
                array_map('intval', $data['member_user_ids'] ?? []),
                [(int) $captainUser->id]
            ));

            // Авто-название: для tournament_individual без явного имени — фамилии игроков (пляж)
            // или случайное короткое название (классика); иначе — по фамилии капитана, как раньше.
            $teamName = trim($data['name'] ?? '');
            if (empty($teamName)) {
                if (($event->registration_mode ?? '') === 'tournament_individual') {
                    $namingMembers = \App\Models\User::whereIn('id', array_merge([(int) $captainUser->id], $additionalMemberIds))
                        ->get();
                    $teamName = app(\App\Services\TournamentTeamNamingService::class)->generate(
                        $event,
                        $namingMembers,
                        !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null
                    );
                } else {
                    $capName = $captainUser->last_name ?: ($captainUser->first_name ?: $captainUser->name);
                    $teamName = 'Команда ' . $capName;
                }
            }

            // Команда + все дополнительные участники — одной транзакцией: если добавление
            // ЛЮБОГО участника упадёт (дубль в другой команде, лимит состава и т.п.),
            // не должна оставаться полусозданная команда с частью участников.
            $team = DB::transaction(function () use ($service, $event, $captainUser, $teamName, $data, $isOrganizerOrAdmin, $additionalMemberIds, $request) {
                $team = $service->createTeam(
                    event: $event,
                    captain: $captainUser,
                    name: $teamName,
                    occurrenceId: !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null,
                    teamKind: $data['team_kind'] ?? null,
                    captainPositionCode: $data['captain_position_code'] ?? null,
                    autoApprove: $isOrganizerOrAdmin,
                );

                // Индивидуальная запись: у отмеченных игроков амплуа уже есть в записи на тур.
                // Раньше участники добавлялись БЕЗ амплуа → в классике сервис отказывал
                // («нужно указать амплуа») и откатывал всю команду. Плюс проверяем состав по
                // схеме ДО добавления: на позицию нельзя поставить больше, чем в схеме
                // (4-2: 2 связующих + 4 доигровщика); меньше — можно, команду дополнят позже.
                $regPositions = [];
                if (!empty($additionalMemberIds) && !empty($data['occurrence_id'])) {
                    $regPositions = \App\Models\EventRegistration::where('occurrence_id', (int) $data['occurrence_id'])
                        ->whereIn('user_id', $additionalMemberIds)
                        ->whereNull('cancelled_at')
                        ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                        ->pluck('position', 'user_id')
                        ->all();
                }
                $capacity = !empty($additionalMemberIds) ? $service->getPositionCapacity($team->fresh()) : [];
                if (!empty($capacity)) {
                    $want = [];
                    foreach ($additionalMemberIds as $memberId) {
                        $p = $regPositions[$memberId] ?? null;
                        if ($p !== null && array_key_exists($p, $capacity)) {
                            $want[$p] = ($want[$p] ?? 0) + 1;
                        }
                    }
                    $over = [];
                    foreach ($capacity as $code => $info) {
                        $total = (int) $info['current'] + (int) ($want[$code] ?? 0);
                        if ($total > (int) $info['max']) {
                            $over[] = "{$info['label']} — {$total} из {$info['max']}";
                        }
                    }
                    if (!empty($over)) {
                        $scheme = collect($capacity)->map(fn ($i) => "{$i['label']} {$i['max']}")->implode(', ');
                        throw new DomainException(
                            'Состав не соответствует схеме (' . $scheme . '): ' . implode('; ', $over)
                            . '. Отметки сохранены: снимите лишних и нажмите «Создать» ещё раз.'
                        );
                    }
                }

                foreach ($additionalMemberIds as $memberId) {
                    $p = $regPositions[$memberId] ?? null;
                    $service->addMemberByOrganizer(
                        team: $team,
                        player: \App\Models\User::findOrFail($memberId),
                        organizer: $request->user(),
                        teamRole: $p === 'reserve' ? 'reserve' : 'player',
                        positionCode: ($p !== null && array_key_exists($p, $capacity)) ? $p : null,
                    );
                }

                return $team;
            });

            $this->dispatchAnnounceRefresh($event, !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null);

            // М/Ж-несоответствие настройкам регистрации — предупреждение, не блокировка.
            $genderWarnings = $service->teamGenderWarnings($team);
            $genderWarningMsg = !empty($genderWarnings)
                ? 'Состав не соответствует заявленным параметрам регистрации: ' . $genderWarnings[0]
                : null;

            // Куда редиректить — решаем по КОНТЕКСТУ запроса (какая форма его отправила),
            // не по роли и не по тому, первая ли это команда события:
            // - форма на странице управления турниром (setup.blade.php) шлёт скрытое поле
            //   from_setup=1 — организатор наполняет турнир командами, удобнее остаться
            //   на той же странице, чтобы сразу создать следующую;
            // - форма на публичной странице регистрации (players.blade.php) этого поля
            //   не шлёт — обычный флоу самозаписи участника, ВСЕГДА на страницу своей
            //   только что созданной команды, даже если регистрируется сам организатор/админ.
            // isOrganizerOrAdmin здесь — доп. проверка прав (без неё игрок не смог бы просто
            // подделав скрытое поле в чужой форме попасть в setup), сам факт наличия поля
            // на решение "чья это команда" не влияет.
            if ($request->boolean('from_setup') && $isOrganizerOrAdmin) {
                $redirect = redirect()
                    ->route('tournament.setup', array_filter([
                        'event'         => $event->id,
                        'occurrence_id' => !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null,
                    ]))
                    ->with('success', __('Команда создана ✅'));
                if ($genderWarningMsg) $redirect->with('warning', $genderWarningMsg);
                return $redirect;
            }

            $redirect = redirect()
                ->route('tournamentTeams.show', [$event, $team])
                ->with('success', __('Команда создана ✅'));
            if ($genderWarningMsg) $redirect->with('warning', $genderWarningMsg);
            return $redirect;
        } catch (DomainException $e) {
            return back()
                ->withErrors(['team' => $e->getMessage()])
                ->withInput();
        }
    }

    public function confirmMember(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        abort_unless((int) $team->captain_user_id === (int) $request->user()->id, 403);

        try {
            $service->confirmMember($team, $member->id, $request->user());
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return back()->with('success', __('Игрок подтверждён ✅'));
        } catch (DomainException $e) {
            return back()->withErrors([
                'member' => $e->getMessage(),
            ]);
        }
    }

    public function declineMember(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        abort_unless((int) $team->captain_user_id === (int) $request->user()->id, 403);

        try {
            $service->declineMember($team, $member->id, $request->user());
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return back()->with('success', __('Игрок отклонён.'));
        } catch (DomainException $e) {
            return back()->withErrors([
                'member' => $e->getMessage(),
            ]);
        }
    }

    public function removeMember(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        $canRemove = (int) $team->captain_user_id === (int) $request->user()->id
            || (int) $event->organizer_id === (int) $request->user()->id
            || $request->user()->isAdmin();
        abort_unless($canRemove, 403);

        try {
            $service->removeMember($team, $member->id, $request->user());
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return back()->with('success', __('Игрок удалён из команды.'));
        } catch (DomainException $e) {
            return back()->withErrors([
                'member' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Смена позиции (амплуа) подтверждённого игрока капитаном или организатором.
     */
    public function updateMemberPosition(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        $canManage = (int) $team->captain_user_id === (int) $request->user()->id
            || (int) $event->organizer_id === (int) $request->user()->id
            || $request->user()->isAdmin();
        abort_unless($canManage, 403);

        $data = $request->validate([
            'position_code' => ['required', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender'],
        ]);

        try {
            $service->changeMemberPosition($team, $member, $data['position_code'], $request->user()->id);
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return redirect()->route('tournamentTeams.show', [$event, $team])->with('success', __('Позиция игрока изменена.'));
        } catch (DomainException $e) {
            return redirect()->route('tournamentTeams.show', [$event, $team])->withErrors([
                'member' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Ракировка ДО распределения по командам (индивидуальная запись, страница setup):
     * два записавшихся на тур игрока, ещё не состоящих в командах, меняются амплуа
     * в своих записях (event_registrations.position). Число мест по амплуа не меняется.
     */
    public function swapRegistrationPositions(Request $request, Event $event): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || (int) $event->organizer_id === (int) $user->id), 403);

        $data = $request->validate([
            'occurrence_id' => ['required', 'integer'],
            'user_a'        => ['required', 'integer'],
            'user_b'        => ['required', 'integer', 'different:user_a'],
        ]);
        $occurrence = EventOccurrence::where('event_id', $event->id)->findOrFail((int) $data['occurrence_id']);
        $back = redirect()->route('tournament.setup', ['event' => $event->id, 'occurrence_id' => $occurrence->id]);

        $inTeam = EventTeamMember::whereHas('team', fn ($q) => $q->where('event_id', $event->id)->where('occurrence_id', $occurrence->id))
            ->whereIn('user_id', [(int) $data['user_a'], (int) $data['user_b']])
            ->exists();
        if ($inTeam) {
            return $back->withErrors(['team' => __('Игрок уже в команде — меняйте амплуа на странице команды.')]);
        }

        $regs = \App\Models\EventRegistration::where('occurrence_id', $occurrence->id)
            ->whereIn('user_id', [(int) $data['user_a'], (int) $data['user_b']])
            ->whereNull('cancelled_at')
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
            ->with('user')
            ->get()
            ->keyBy('user_id');
        $a = $regs->get((int) $data['user_a']);
        $b = $regs->get((int) $data['user_b']);
        if (!$a || !$b) {
            return $back->withErrors(['team' => __('Игрок не записан на этот тур.')]);
        }
        if (empty($a->position) || empty($b->position) || $a->position === $b->position) {
            return $back->withErrors(['team' => __('У игроков одинаковое или не указанное амплуа — меняться нечем.')]);
        }

        DB::transaction(function () use ($a, $b) {
            [$pa, $pb] = [$a->position, $b->position];
            $a->position = $pb;
            $a->save();
            $b->position = $pa;
            $b->save();
        });

        $this->dispatchAnnounceRefresh($event, (int) $occurrence->id);

        return $back->with('success', __('Ракировка выполнена: :a и :b поменялись амплуа.', [
            'a' => trim(($a->user->last_name ?? '') . ' ' . ($a->user->first_name ?? '')),
            'b' => trim(($b->user->last_name ?? '') . ' ' . ($b->user->first_name ?? '')),
        ]));
    }

    /**
     * Ракировка: игрок меняется амплуа с другим игроком своей команды.
     */
    public function swapMemberPositions(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        $canManage = (int) $team->captain_user_id === (int) $request->user()->id
            || (int) $event->organizer_id === (int) $request->user()->id
            || $request->user()->isAdmin();
        abort_unless($canManage, 403);

        $data = $request->validate([
            'other_member_id' => ['required', 'integer'],
        ]);
        $other = EventTeamMember::query()
            ->where('event_team_id', $team->id)
            ->find((int) $data['other_member_id']);
        abort_unless($other, 404);

        try {
            $service->swapMemberPositions($team, $member, $other, $request->user()->id);
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return redirect()->route('tournamentTeams.show', [$event, $team])->with('success', __('Ракировка выполнена: :a и :b поменялись амплуа.', [
                'a' => $member->user->name ?? '',
                'b' => $other->user->name ?? '',
            ]));
        } catch (DomainException $e) {
            return redirect()->route('tournamentTeams.show', [$event, $team])->withErrors(['member' => $e->getMessage()]);
        }
    }

    /**
     * Перевод игрока между основным составом и запасными в рамках команды
     * (не путать с командным резервом/листом ожидания турнира).
     */
    public function updateMemberTeamRole(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        $canManage = (int) $team->captain_user_id === (int) $request->user()->id
            || (int) $event->organizer_id === (int) $request->user()->id
            || $request->user()->isAdmin();
        abort_unless($canManage, 403);

        $data = $request->validate([
            'team_role' => ['required', 'string', 'in:player,reserve'],
        ]);

        try {
            $service->changeMemberTeamRole($team, $member, $data['team_role'], $request->user()->id);
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return redirect()->route('tournamentTeams.show', [$event, $team])->with('success', __('Роль игрока в команде изменена.'));
        } catch (DomainException $e) {
            return redirect()->route('tournamentTeams.show', [$event, $team])->withErrors([
                'member' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Замена: запасной выходит в основу вместо выбранного игрока основного состава (тот уходит на скамейку).
     */
    public function swapMembers(
        Request $request,
        Event $event,
        EventTeam $team,
        EventTeamMember $member,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $member->event_team_id === (int) $team->id, 404);
        $canManage = (int) $team->captain_user_id === (int) $request->user()->id
            || (int) $event->organizer_id === (int) $request->user()->id
            || $request->user()->isAdmin();
        abort_unless($canManage, 403);

        $data = $request->validate([
            'out_member_id' => ['required', 'integer'],
        ]);

        $out = EventTeamMember::query()
            ->where('event_team_id', $team->id)
            ->find((int) $data['out_member_id']);
        abort_unless($out, 404);

        try {
            $service->swapMembers($team, $member, $out, $request->user()->id);
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            return redirect()->route('tournamentTeams.show', [$event, $team])->with('success', __('Замена выполнена: :in вышел(ла) в основу вместо :out.', ['in' => $member->user->name ?? '', 'out' => $out->user->name ?? '']));
        } catch (DomainException $e) {
            return redirect()->route('tournamentTeams.show', [$event, $team])->withErrors(['member' => $e->getMessage()]);
        }
    }

    /**
     * Организатор/админ добавляет игрока в команду напрямую (без invite).
     */
    public function addMemberByOrganizer(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user    = $request->user();
        $isAdmin = ($user->role ?? null) === 'admin';
        $isOrg   = (int) $event->organizer_id === (int) $user->id;
        abort_unless($isAdmin || $isOrg, 403);

        $team->loadMissing('event.gameSettings');
        $positionRules = ((string) $team->team_kind === 'classic_team' || ((string) $team->team_kind === 'beach_pair' && $team->event?->registersByBeachRoles()))
            ? ['nullable', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender']
            : ['nullable'];

        $data = $request->validate([
            'user_id'       => ['required', 'integer', 'exists:users,id'],
            'team_role'     => ['required', 'string', 'in:player,reserve'],
            'position_code' => $positionRules,
        ]);

        $player = \App\Models\User::findOrFail((int) $data['user_id']);

        // Ручное добавление идёт в обход диапазона и «надёжной силы», но с предупреждением и подтверждением
        $rangeWarn = app(\App\Services\MemberEligibilityService::class)->manualRangeWarning($player, $event);
        $rangeOk = (bool) $request->input('range_ok');
        if ($rangeWarn && !$rangeOk) {
            return back()->with('range_confirm', [
                'message'       => $rangeWarn['message'],
                'action'        => route('tournamentTeams.addMemberByOrganizer', [$event, $team]),
                'fields'        => ['user_id' => $player->id, 'team_role' => $data['team_role'], 'position_code' => $data['position_code'] ?? ''],
                'confirm_value' => \App\Services\RatingAdjustAccess::canConfirm($user, $player) ? $rangeWarn['confirm_value'] : null,
            ]);
        }

        try {
            $service->addMemberByOrganizer(
                team:         $team,
                player:       $player,
                organizer:    $user,
                teamRole:     (string) $data['team_role'],
                positionCode: ($data['position_code'] ?? null) ?: null,
                overrideRange: (bool) $rangeWarn,
                confirmRating: (bool) $request->input('confirm_rating'),
            );
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);

            $redirect = back()->with('success', __('Игрок добавлен в команду ✅'));
            // М/Ж-несоответствие настройкам регистрации — НЕ блокирует сохранение,
            // только предупреждение организатору (по явному решению задачи).
            // Два независимых источника: (1) сам добавленный игрок против
            // only_male/only_female (обычно блокирует MemberEligibilityService,
            // но для этого пути отключено — см. addMemberByOrganizer()), (2) состав
            // команды целиком против mixed_5050/mixed_limited (TournamentTeamService::
            // teamGenderWarnings()).
            $genderWarning = app(\App\Services\MemberEligibilityService::class)->genderIssueFor($player, $event);
            $teamWarnings  = $service->teamGenderWarnings($team);
            $warningText = $genderWarning
                ? 'Состав не соответствует заявленным параметрам регистрации: ' . $genderWarning
                : (!empty($teamWarnings) ? 'Состав не соответствует заявленным параметрам регистрации: ' . $teamWarnings[0] : null);
            if ($warningText) {
                $redirect->with('warning', $warningText);
            }
            return $redirect;
        } catch (DomainException $e) {
            return back()->withErrors(['add_member' => $e->getMessage()]);
        }
    }

    public function submitApplication(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $team->captain_user_id === (int) $request->user()->id, 403);

        $allowIncomplete = (bool) $request->input('allow_incomplete', false);

        // Платный турнир и несколько способов оплаты: капитан обязан выбрать способ при подаче заявки
        $paymentMethod = null;
        $tSettings = \App\Models\EventTournamentSetting::where('event_id', $event->id)->first();
        if ($tSettings?->isPaymentRequired() && (int) $event->price_minor > 0) {
            $offered = \App\Models\PaymentSetting::offeredFor((int) $event->organizer_id);
            if ($offered) {
                $paymentMethod = (string) $request->input('payment_method');
                if (!in_array($paymentMethod, $offered, true)) {
                    return back()->withErrors(['application' => __('Выберите способ оплаты.')]);
                }
            }
        }

        try {
            $service->submitApplication($team, $request->user(), $allowIncomplete, $paymentMethod);

            return back()->with('success', __('Заявка на турнир подана ✅'));
        } catch (DomainException $e) {
            return back()->withErrors([
                'application' => $e->getMessage(),
            ]);
        }
    }

    /** Оплата участия: игрок выбрал способ (или нажал «Оплатить») — создаём/переключаем платёж и ведём на оплату. */
    public function pay(
        Request $request,
        Event $event,
        EventTeam $team,
        \App\Services\TournamentPaymentService $payments
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $user = $request->user();

        $payment = $payments->paymentFor($team, $user);
        if (!$payment) {
            $payments->ensurePayments($team->fresh());
            $payment = $payments->paymentFor($team->fresh(), $user);
        }
        abort_unless($payment && (int) $payment->user_id === (int) $user->id, 403);

        $offered = \App\Models\PaymentSetting::offeredFor((int) $event->organizer_id);
        $method  = (string) $request->input('payment_method', $payment->method);
        if ($offered && $request->filled('payment_method') && !in_array($method, $offered, true)) {
            return back()->withErrors(['application' => __('Выберите способ оплаты.')]);
        }

        try {
            if ($method !== $payment->method || !$payment->yoomoney_confirmation_url) {
                $payment = $payments->applyMethod($payment, $method);
            }
        } catch (DomainException $e) {
            return back()->withErrors(['application' => $e->getMessage()]);
        }

        if ($payment->method === 'yoomoney') {
            if ($payment->yoomoney_confirmation_url) {
                return redirect()->away($payment->yoomoney_confirmation_url);
            }
            // комиссия «сверху» — игрок выберет способ ЮKassa на нашей странице
            return redirect()->route('payments.online.choose', $payment);
        }

        return back()->with('success', __('Способ оплаты выбран ✅'));
    }

    public function revokeApplication(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user = $request->user();
        $isCaptain = (int) $team->captain_user_id === (int) $user->id;
        $isAdmin = ($user->role ?? null) === 'admin';
        abort_unless($isCaptain || $isAdmin, 403);

        try {
            $service->revokeApplication($team, $user);
            return back()->with('success', __('events.tapp_revoked_msg'));
        } catch (DomainException $e) {
            return back()->withErrors(['application' => $e->getMessage()]);
        }
    }

    public function destroy(
        Request $request,
        Event $event,
        EventTeam $team
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user = $request->user();
        $isOrganizer = (int) $event->organizer_id === (int) $user->id || $user->isAdmin();
        abort_unless($isOrganizer, 403, 'Только организатор может удалить команду.');

        $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;

        // Удаляем заявку
        \App\Models\EventTeamApplication::where('event_team_id', $team->id)->delete();

        // Удаляем приглашения
        \App\Models\EventTeamInvite::where('event_team_id', $team->id)->delete();

        // Удаляем членов
        $team->members()->delete();

        // Запоминаем ДО удаления: освободился ли основной слот (нелиговый турнир)
        $wasMainSlot = $team->reserve_position === null && !$event->season_id && $occurrenceId !== null;
        $wasReserve  = $team->reserve_position !== null && !$event->season_id && $occurrenceId !== null;

        // Удаляем команду
        $team->delete();

        if ($wasMainSlot) {
            // Предлагаем освободившееся место первой команде из резерва
            app(TournamentTeamService::class)->fillFromEventReserve((int) $event->id, $occurrenceId);
        } elseif ($wasReserve) {
            app(TournamentTeamService::class)->reindexEventReserve((int) $event->id, $occurrenceId);
        }

        $this->dispatchAnnounceRefresh($event, $occurrenceId);

        return redirect()
            ->route('tournament.setup', array_filter([
                'event'         => $event->id,
                'occurrence_id' => $occurrenceId,
            ]))
            ->with('success', __("Команда удалена."));
    }

    /**
     * Организатор предлагает команде из резерва (нелиговый турнир) свободное место:
     * капитану уходит уведомление с подтверждением на 2 часа.
     */
    public function offerReserveSpot(Request $request, Event $event, EventTeam $team): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $user = $request->user();
        abort_unless((int) $event->organizer_id === (int) $user->id || $user->isAdmin(), 403);

        $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;
        $back = redirect()->route('tournament.setup', array_filter([
            'event'         => $event->id,
            'occurrence_id' => $occurrenceId,
        ]));

        $service = app(TournamentTeamService::class);

        if ($team->reserve_position === null || $event->season_id || !$occurrenceId) {
            return $back->with('error', __('Команда не в резерве.'));
        }
        if ($team->confirmation_token !== null) {
            return $back->with('error', __('Этой команде место уже предложено.'));
        }
        if ($service->eventTournamentIsFull($event, $occurrenceId)) {
            return $back->with('error', __('Свободных мест в основном составе нет.'));
        }

        $service->offerEventReserveSpot($team);

        return $back->with('success', __('Команде «:team» предложено место (подтверждение — 2 часа).', ['team' => $team->name]));
    }

    /**
     * Организатор переводит команду в резерв.
     * beach_pair: расформировать + создать соло-пары для каждого участника (→ «Ищут партнёра»).
     * classic_team (лиговый): TournamentLeagueTeam.status='reserve' — появляется в блоке «Лист ожидания» на setup.
     * classic_team (нелиговый): EventTeam.reserve_position — появляется в счётчике резерва.
     */
    public function sendTeamToWaitlist(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $user = $request->user();
        $isOrganizer = (int) $event->organizer_id === (int) $user->id || $user->isAdmin();
        abort_unless($isOrganizer, 403);

        $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;
        $teamKind     = $team->team_kind;
        $teamName     = $team->name;

        $redirectUrl = route('tournament.setup', $event);
        if ($occurrenceId) {
            $redirectUrl .= '?occurrence_id=' . $occurrenceId;
        }

        if ($teamKind === 'beach_pair') {
            // Beach: расформировать + соло-пары → «Ищут партнёра»
            $members = $team->members()->with('user')
                ->where('confirmation_status', 'confirmed')
                ->get();

            \App\Models\EventTeamApplication::where('event_team_id', $team->id)->delete();
            \App\Models\EventTeamInvite::where('event_team_id', $team->id)->delete();
            $team->members()->delete();
            $team->delete();

            $errors   = [];
            $settings = EventTournamentSetting::where('event_id', $event->id)->first();
            $autoApprove = ($settings?->application_mode ?? 'manual') === 'auto';
            foreach ($members as $m) {
                $mu       = $m->user;
                $soloName = trim(($mu->last_name ?? '') . ' ' . ($mu->first_name ? mb_substr($mu->first_name, 0, 1) . '.' : ''));
                if ($soloName === '' || $soloName === '.') {
                    $soloName = $mu->name ?? 'Новая пара';
                }
                try {
                    $service->createTeam(
                        event: $event,
                        captain: $mu,
                        name: $soloName,
                        occurrenceId: $occurrenceId,
                        teamKind: 'beach_pair',
                        autoApprove: $autoApprove,
                    );
                } catch (\Exception $e) {
                    $errors[] = $e->getMessage();
                }
            }

            $this->dispatchAnnounceRefresh($event, $occurrenceId);

            $msg = __('Команда «:team» переведена в резерв.', ['team' => $teamName]);
            if ($errors) {
                $msg .= ' Ошибки: ' . implode('; ', $errors);
            }
            return redirect($redirectUrl)->with('success', $msg);
        }

        // Classic: перевести в резерв через правильный механизм (не occurrence_waitlist)
        $seasonEvent = $occurrenceId
            ? \App\Models\TournamentSeasonEvent::where('occurrence_id', $occurrenceId)->first()
            : null;

        if ($seasonEvent?->league_id) {
            // Лиговый турнир: TournamentLeagueTeam → reserve
            $league = \App\Models\TournamentLeague::find($seasonEvent->league_id);
            $leagueTeam = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                ->where('team_id', $team->id)
                ->first();

            if (!$leagueTeam) {
                $captainId = $team->captain_user_id
                    ?? $team->members()->where('role_code', 'captain')->value('user_id')
                    ?? $team->members()->first()?->user_id;
                if ($captainId) {
                    $leagueTeam = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                        ->where('user_id', $captainId)
                        ->first();
                }
            }

            if ($leagueTeam && $league) {
                $leagueTeam->eliminate($league->nextReservePosition());
            }
        } else {
            // Нелиговый турнир: EventTeam → reserve_position
            $maxReserve = \App\Models\EventTeam::where('event_id', $event->id)
                ->whereNotNull('reserve_position')
                ->max('reserve_position') ?? 0;
            $team->update([
                'reserve_position' => $maxReserve + 1,
                'status'           => 'reserve',
            ]);
        }

        $this->dispatchAnnounceRefresh($event, $occurrenceId);

        return redirect($redirectUrl)->with('success', __('Команда «:team» переведена в резерв.', ['team' => $teamName]));
    }


    /**
     * Капитан/организатор снимает команду с конкретного тура — переводит в резерв дивизиона.
     * Для нелиговых турниров: обновляет EventTeam.status = 'reserve'.
     */
    public function withdrawTeam(Request $request, Event $event, EventTeam $team): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user        = $request->user();
        $isCaptain   = (int) $team->captain_user_id === (int) $user->id;
        $isOrganizer = (int) $event->organizer_id   === (int) $user->id || $user->isAdmin();
        abort_unless($isCaptain || $isOrganizer, 403);

        $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;
        $teamName     = $team->name;

        $seasonEvent = $occurrenceId
            ? \App\Models\TournamentSeasonEvent::where('occurrence_id', $occurrenceId)->first()
            : null;

        if ($seasonEvent?->league_id) {
            $league     = \App\Models\TournamentLeague::find($seasonEvent->league_id);
            $leagueTeam = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                ->where('team_id', $team->id)
                ->first();
            if (!$leagueTeam && $team->captain_user_id) {
                $leagueTeam = \App\Models\TournamentLeagueTeam::where('league_id', $seasonEvent->league_id)
                    ->where('user_id', $team->captain_user_id)
                    ->first();
            }
            if ($leagueTeam && $league) {
                $leagueTeam->eliminate($league->nextReservePosition());
            }
        } else {
            $maxReserve = \App\Models\EventTeam::where('event_id', $event->id)
                ->whereNotNull('reserve_position')
                ->max('reserve_position') ?? 0;
            $team->update([
                'reserve_position' => $maxReserve + 1,
                'status'           => 'reserve',
            ]);
        }

        $this->dispatchAnnounceRefresh($event, $occurrenceId);

        return redirect()
            ->route('tournamentTeams.show', [$event, $team])
            ->with('success', __('Команда «:team» переведена в резерв.', ['team' => $teamName]));
    }

    /**
     * Игрок отправляет запрос на вступление в пару с вакантным местом.
     */
    public function joinRequest(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $user = $request->user();
        abort_unless($user, 403);

        // Проверка незаполненных полей профиля
        $occurrence = $team->occurrence_id ? \App\Models\EventOccurrence::find($team->occurrence_id) : null;
        $missingFields = $user->getMissingFieldsForEvent($event, $occurrence);
        if (!empty($missingFields)) {
            $returnTo = route('events.show', array_filter([
                'event' => (int) $event->id,
                'occurrence' => $occurrence ? (int) $occurrence->id : null,
            ]));
            $profileUrl = route('profile.complete') . '?' . http_build_query([
                'missing'   => implode(',', $missingFields),
                'return_to' => $returnTo,
            ]);
            return redirect($profileUrl);
        }

        try {
            $service->joinRequest($team, $user);
            return back()->with('success', __('Запрос на вступление отправлен. Ожидайте ответа капитана.'));
        } catch (DomainException $e) {
            return back()->withErrors(['join' => $e->getMessage()]);
        }
    }

    /**
     * Капитан сохраняет текущую команду как шаблон в профиль.
     */
    public function saveToProfile(Request $request, Event $event, EventTeam $team): RedirectResponse
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');
        abort_unless((int) $team->captain_user_id === (int) $user->id, 403);

        $team->load('members.user');
        $name = $request->input('team_name', $team->name);

        $direction = (string) ($event->direction ?? 'classic');
        $subtype   = (string) ($event->gameSettings?->subtype ?? '');

        DB::beginTransaction();
        try {
            $userTeam = \App\Models\UserTeam::create([
                'user_id'   => $user->id,
                'name'      => $name,
                'direction' => $direction,
                'subtype'   => $subtype ?: null,
            ]);

            foreach ($team->members as $member) {
                \App\Models\UserTeamMember::create([
                    'user_team_id'  => $userTeam->id,
                    'user_id'       => (int) $member->user_id,
                    'role_code'     => $member->team_role ?: $member->role_code ?: 'player',
                    'position_code' => $member->position_code ?: null,
                ]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', __('Не удалось сохранить команду: :msg', ['msg' => $e->getMessage()]));
        }

        return back()->with('success', __('Команда «:name» сохранена в профиле ✅', ['name' => e($name)]));
    }

    /**
     * Создать EventTeam из сохранённого шаблона UserTeam.
     */
    public function fromSaved(Request $request, Event $event, TournamentTeamService $service): RedirectResponse
    {
        $user = $request->user();
        if (!$user) return redirect()->route('login');

        $data = $request->validate([
            'user_team_id'          => ['required', 'integer', 'exists:user_teams,id'],
            'occurrence_id'         => ['nullable', 'integer', 'exists:event_occurrences,id'],
            'captain_position_code' => ['nullable', 'string', 'in:setter,outside,opposite,middle,libero,blocker,defender'],
        ]);

        $userTeam = \App\Models\UserTeam::with('members.user')->find((int) $data['user_team_id']);
        if (!$userTeam || (int) $userTeam->user_id !== (int) $user->id) abort(403);

        $event->loadMissing(['gameSettings', 'tournamentSetting']);

        // Проверка размера команды
        $validationSvc = app(\App\Services\UserTeamValidationService::class);
        $sizeError = $validationSvc->checkTeamSize($userTeam, $event);
        if ($sizeError) {
            return redirect()->route('user.teams.edit', $userTeam->id)
                ->with('team_size_error', $sizeError)
                ->withInput(['event_id' => $event->id])
                ->with('return_event_id', $event->id);
        }

        // Валидация участников
        $occurrence = null;
        if (!empty($data['occurrence_id'])) {
            $occurrence = \App\Models\EventOccurrence::find((int) $data['occurrence_id']);
        }
        $memberErrors = $validationSvc->validateForEvent($userTeam, $event, $occurrence);

        if ($memberErrors) {
            return redirect()
                ->route('user.teams.edit', ['team' => $userTeam->id, 'event_id' => $event->id])
                ->with('team_validation_errors', $memberErrors)
                ->with('return_event_id', $event->id);
        }

        // Позиция капитана
        $captainPos = $data['captain_position_code']
            ?? $userTeam->members->firstWhere('user_id', $user->id)?->position_code;

        try {
            $team = $service->createTeam(
                event: $event,
                captain: $user,
                name: $userTeam->name,
                occurrenceId: !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null,
                teamKind: $event->direction === 'beach' ? 'beach_pair' : 'classic_team',
                captainPositionCode: $captainPos,
                captainOnBench: (bool) ($userTeam->members->firstWhere('user_id', $user->id)?->is_reserve ?? false),
            );

            // Приглашаем остальных участников
            foreach ($userTeam->members as $member) {
                if ((int) $member->user_id === (int) $user->id) continue;
                if (!$member->user) continue;
                $memberPos = $member->position_code ?: null;
                if ($memberPos === null && $team->team_kind === 'beach_pair' && $event->registersByBeachRoles()) {
                    // Пара «По амплуа» из шаблона без амплуа: партнёр получает противоположное капитану
                    $memberPos = $captainPos === 'blocker' ? 'defender' : ($captainPos === 'defender' ? 'blocker' : null);
                }
                try {
                    app(\App\Services\TournamentTeamInviteService::class)->createInvite(
                        team: $team,
                        invitedUserId: (int) $member->user_id,
                        invitedByUserId: (int) $user->id,
                        teamRole: $member->role_code ?: 'player',
                        positionCode: $memberPos,
                    );
                } catch (\Exception $e) {
                    // Пропускаем ошибки приглашения (игрок уже в команде и т.д.)
                }
            }
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->dispatchAnnounceRefresh($event, !empty($data['occurrence_id']) ? (int) $data['occurrence_id'] : null);

        return redirect()->route('tournamentTeams.show', [$event, $team])
            ->with('success', __('Команда создана из шаблона ✅ Участники получили приглашения.'));
    }

    /**
     * Игрок покидает команду.
     */
    public function leaveTeam(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service,
        WaitlistService $waitlistService
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user = $request->user();
        abort_unless($user, 403);

        if ($lockError = $this->cancelLockError($event, $team, $user)) {
            return back()->withErrors(['leave' => $lockError]);
        }

        $addToWaitlist = $request->boolean('add_to_waitlist');
        $occurrenceId  = $team->occurrence_id ? (int) $team->occurrence_id : null;
        $teamKind      = $team->team_kind;

        // Запоминаем позицию участника до удаления (для classic_team waitlist)
        $memberPositionCode = null;
        if ($addToWaitlist && $occurrenceId && $teamKind !== 'beach_pair') {
            $member = $team->members()->where('user_id', $user->id)->first();
            $memberPositionCode = $member?->position_code ?: null;
        }

        try {
            $service->leaveTeam($team, (int) $user->id);
            $this->dispatchAnnounceRefresh($event, $occurrenceId);

            $successMsg = 'Вы покинули команду.';

            if ($addToWaitlist && $occurrenceId) {
                if ($teamKind === 'beach_pair') {
                    // Для пляжного турнира: создаём новую пару с игроком как капитаном
                    try {
                        $settings   = EventTournamentSetting::where('event_id', $event->id)->first();
                        $autoApprove = ($settings?->application_mode ?? 'manual') === 'auto';
                        $teamName   = trim(($user->last_name ?? '') . ' ' . ($user->first_name ? mb_substr($user->first_name, 0, 1) . '.' : ''));
                        if ($teamName === '' || $teamName === '.') {
                            $teamName = $user->name ?? 'Новая пара';
                        }
                        $newTeam = $service->createTeam(
                            event: $event,
                            captain: $user,
                            name: $teamName,
                            occurrenceId: $occurrenceId,
                            teamKind: 'beach_pair',
                            autoApprove: $autoApprove,
                        );
                        $successMsg .= ' Создана новая пара — ищите партнёра.';
                    } catch (\Exception $e) {
                        $successMsg .= ' Не удалось создать пару: ' . $e->getMessage();
                    }
                } else {
                    // Для обычного мероприятия: occurrence_waitlist
                    $occurrence = EventOccurrence::find($occurrenceId);
                    if ($occurrence) {
                        $positions = $memberPositionCode ? [$memberPositionCode] : [];
                        try {
                            $waitlistService->join($occurrence, $user, $positions);
                            $successMsg .= ' Вы добавлены в лист ожидания.';
                        } catch (\Exception $e) {
                            $successMsg .= ' Не удалось добавить в лист ожидания: ' . $e->getMessage();
                        }
                    }
                }
            }

            return redirect()
                ->route('events.show', $event)
                ->with('success', $successMsg);
        } catch (DomainException $e) {
            return back()->withErrors(['leave' => $e->getMessage()]);
        }
    }

    /**
     * Случайное распределение индивидуально записавшихся по командам.
     * Доступно только организатору / администратору.
     */
    public function distributeIndividual(
        Request $request,
        Event $event,
        TournamentTeamDistributionService $service
    ): \Illuminate\Http\JsonResponse {
        $user = $request->user();
        abort_unless($user, 403);
        abort_unless(
            $user->role === 'admin' || (int)$event->organizer_id === (int)$user->id,
            403
        );

        $occurrenceId = (int)$request->input('occurrence_id', 0);
        $occurrence   = $occurrenceId
            ? EventOccurrence::where('event_id', $event->id)->findOrFail($occurrenceId)
            : EventOccurrence::where('event_id', $event->id)->orderBy('starts_at')->firstOrFail();

        $mode   = $request->input('mode') === 'level' ? 'level' : 'random';
        $result = $service->distributeRandom($event, $occurrence, $mode);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    /**
     * "Отменить распределение" — разбирает ВСЕ команды текущего тура (и созданные
     * "Распределить случайно", и вручную через "Создать команду"/"Добавить в
     * команду"), возвращая всех игроков в пул нераспределённых. Регистрации на
     * occurrence (event_registrations) не трогаются — тот же принцип, что и у
     * обычного удаления одной команды (destroy()): команда/участники команды —
     * это отдельный слой над регистрацией, а не сама регистрация.
     */
    public function disbandAllTeams(Request $request, Event $event): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 403);
        abort_unless(
            $user->role === 'admin' || (int) $event->organizer_id === (int) $user->id,
            403
        );

        $occurrenceId = (int) $request->input('occurrence_id', 0);
        $occurrence   = $occurrenceId
            ? EventOccurrence::where('event_id', $event->id)->findOrFail($occurrenceId)
            : EventOccurrence::where('event_id', $event->id)->orderBy('starts_at')->firstOrFail();

        $teams = EventTeam::where('event_id', $event->id)
            ->where('occurrence_id', $occurrence->id)
            ->get();

        if ($teams->isEmpty()) {
            return response()->json([
                'ok'      => false,
                'message' => __('events.tournament_disband_error_empty'),
            ], 422);
        }

        DB::transaction(function () use ($teams) {
            foreach ($teams as $team) {
                \App\Models\EventTeamApplication::where('event_team_id', $team->id)->delete();
                \App\Models\EventTeamInvite::where('event_team_id', $team->id)->delete();
                $team->members()->delete();
                $team->delete();
            }
        });

        $this->dispatchAnnounceRefresh($event, (int) $occurrence->id);

        return response()->json([
            'ok'          => true,
            'message'     => __('events.tournament_disband_success'),
            'teams_count' => $teams->count(),
        ]);
    }

    /**
     * Запрет отмены записи (cancel_self_until / cancel_self_until_waitlist) — тот же
     * гейт, что и для индивидуальной отмены регистрации (EventCancellationGuard),
     * но для самостоятельного выхода из командного состава турнира/кемпа.
     */
    private function cancelLockError(Event $event, EventTeam $team, \App\Models\User $user): ?string
    {
        $occurrence = $team->occurrence
            ?: EventOccurrence::where('event_id', $event->id)->orderBy('starts_at')->first();

        if (!$occurrence) {
            return null;
        }

        $result = app(EventCancellationGuard::class)->check($user, $occurrence);

        return $result->allowed ? null : implode(' ', $result->errors);
    }

    private function dispatchAnnounceRefresh(Event $event, ?int $occurrenceId): void
    {
        $hasChannels = DB::table('event_notification_channels')
            ->where('event_id', (int) $event->id)
            ->exists();
        if (!$hasChannels) {
            return;
        }

        if ($occurrenceId) {
            \App\Jobs\RefreshOccurrenceAnnouncementJob::dispatch($occurrenceId)
                ->onQueue('default')
                ->afterCommit();
            return;
        }

        $ids = DB::table('event_occurrences')
            ->where('event_id', (int) $event->id)
            ->where('starts_at', '>=', now())
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
            ->pluck('id');

        foreach ($ids as $id) {
            \App\Jobs\RefreshOccurrenceAnnouncementJob::dispatch((int) $id)
                ->onQueue('default')
                ->afterCommit();
        }
    }

    // ──────────────────────────────────────────────────────
    // Подтверждение/отклонение места из резерва
    // ──────────────────────────────────────────────────────

    public function reserveConfirmShow(Request $request, Event $event, EventTeam $team, string $token)
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless($team->confirmation_token === $token, 404);
        abort_unless($team->isInReserve(), 404);

        $expired = $team->confirmation_expires_at?->isPast() ?? false;

        return view('tournaments.teams.reserve_confirm', compact('event', 'team', 'token', 'expired'));
    }

    public function reserveConfirmLegacy(Request $request, Event $event, EventTeam $team): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        $token = (string) $request->query('token', '');

        if ($team->isInReserve() && $token !== '' && $team->confirmation_token === $token) {
            return redirect()->route('tournamentTeams.reserveConfirmShow', [$event, $team, $token]);
        }

        return redirect()->route('tournamentTeams.show', [$event, $team]);
    }

    public function reserveConfirm(Request $request, Event $event, EventTeam $team, TournamentTeamService $service): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless($team->isInReserve(), 404);
        $isCaptain = (int) $team->captain_user_id === (int) $request->user()?->id;
        $isOrganizer = (int) $event->organizer_id === (int) $request->user()?->id || $request->user()?->isAdmin();
        abort_unless($isCaptain || $isOrganizer, 403);

        $token = $request->input('token', $team->confirmation_token ?? '');

        try {
            $service->confirmEventReserveSpot($team, $token);
            $this->dispatchAnnounceRefresh($event, $team->occurrence_id ? (int) $team->occurrence_id : null);
            return redirect()->route('tournamentTeams.show', [$event, $team])
                ->with('success', __('Участие подтверждено! Ваша команда в основном составе.'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reserveDecline(Request $request, Event $event, EventTeam $team, TournamentTeamService $service): RedirectResponse
    {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless($team->isInReserve(), 404);
        $isCaptain = (int) $team->captain_user_id === (int) $request->user()?->id;
        $isOrganizer = (int) $event->organizer_id === (int) $request->user()?->id || $request->user()?->isAdmin();
        abort_unless($isCaptain || $isOrganizer, 403);

        $service->expireEventReserveOffer($team);
        return redirect()->route('events.show', $event)
            ->with('success', __('Место передано следующей команде в очереди.'));
    }

    /**
     * Капитан расформировывает команду.
     */
    public function transferCaptain(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);
        abort_unless((int) $team->captain_user_id === (int) $request->user()->id, 403);

        $data = $request->validate([
            'new_captain_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        try {
            $service->transferCaptain($team, (int) $data['new_captain_user_id'], (int) $request->user()->id);
            return back()->with('success', __('Капитанство передано.'));
        } catch (DomainException $e) {
            return back()->withErrors(['transfer' => $e->getMessage()]);
        }
    }

    public function disbandTeam(
        Request $request,
        Event $event,
        EventTeam $team,
        TournamentTeamService $service
    ): RedirectResponse {
        abort_unless((int) $team->event_id === (int) $event->id, 404);

        $user = $request->user();
        abort_unless($user, 403);

        $isOrganizer = (int) $event->organizer_id === (int) $user->id || $user->isAdmin();
        $isCaptain   = (int) $team->captain_user_id === (int) $user->id;
        abort_unless($isCaptain || $isOrganizer, 403);

        if (!$isOrganizer && ($lockError = $this->cancelLockError($event, $team, $user))) {
            return back()->withErrors(['disband' => $lockError]);
        }

        try {
            $occurrenceId = $team->occurrence_id ? (int) $team->occurrence_id : null;
            $service->disbandTeam($team, (int) $user->id, force: $isOrganizer && !$isCaptain);
            $this->dispatchAnnounceRefresh($event, $occurrenceId);

            return redirect()
                ->route('events.show', $event)
                ->with('success', __('Команда расформирована.'));
        } catch (DomainException $e) {
            return back()->withErrors(['disband' => $e->getMessage()]);
        }
    }

}