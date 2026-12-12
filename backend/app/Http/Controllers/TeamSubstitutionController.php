<?php

namespace App\Http\Controllers;

use App\Models\EventTeam;
use App\Models\TeamSubstitution;
use App\Models\TournamentLeague;
use App\Services\TeamSubstitutionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TeamSubstitutionController extends Controller
{
    public function __construct(private TeamSubstitutionService $service) {}

    /**
     * Капитан создаёт запрос на замену одного из участников своей команды.
     */
    public function store(Request $request, TournamentLeague $league): RedirectResponse
    {
        $data = $request->validate([
            'occurrence_id'       => 'required|integer|exists:event_occurrences,id',
            'team_id'             => 'required|integer|exists:event_teams,id',
            'original_player_id'  => 'required|integer|exists:users,id',
            'substitute_player_id'=> 'required|integer|exists:users,id',
            'substitute_source'   => 'required|in:reserve,external',
        ]);

        $team = EventTeam::findOrFail($data['team_id']);
        $actor = $request->user();
        $event = $team->event;

        $isCaptain = (int) $team->captain_user_id === (int) $actor->id;
        $isManager = $actor->isAdmin() || ($event && (int) $event->organizer_id === (int) $actor->id);
        if (!$isCaptain && !$isManager) {
            abort(403);
        }

        $substitute = \App\Models\User::findOrFail((int) $data['substitute_player_id']);
        if ($event) {
            $eligibility = app(\App\Services\MemberEligibilityService::class);
            if ($isManager) {
                // организатор/админ: в обход диапазона и «надёжной силы», но с предупреждением (как ручное добавление)
                $warn = $eligibility->manualRangeWarning($substitute, $event);
                if ($warn && !$request->boolean('range_ok')) {
                    return back()->with('range_confirm', [
                        'message'       => $warn['message'],
                        'action'        => route('leagues.substitutions.store', $league),
                        'fields'        => $request->only(['occurrence_id', 'team_id', 'original_player_id', 'substitute_player_id', 'substitute_source']),
                        'confirm_value' => \App\Services\RatingAdjustAccess::canConfirm($actor, $substitute) ? $warn['confirm_value'] : null,
                    ]);
                }
                if ($warn && $request->boolean('confirm_rating') && \App\Services\RatingAdjustAccess::canConfirm($actor, $substitute)) {
                    \App\Services\PlayerRatingService::confirm($substitute, $warn['direction'], $actor);
                }
            } else {
                // капитан: та же проверка, что при добавлении игрока в команду, с причиной отказа
                $issues = $eligibility->checkMember($substitute, $event);
                if ($issues) {
                    return back()->withErrors(['substitute' => implode('; ', $issues)]);
                }
            }
        }

        $this->service->inviteSubstitute(
            $league->id,
            (int) $data['occurrence_id'],
            (int) $data['team_id'],
            (int) $data['original_player_id'],
            (int) $data['substitute_player_id'],
            $data['substitute_source'],
        );

        return back()->with('success', __('tournaments.substitution_created'));
    }

    /**
     * Резервный игрок предлагает себя как замену капитану.
     */
    public function requestAsSubstitute(Request $request, TournamentLeague $league): RedirectResponse
    {
        $data = $request->validate([
            'occurrence_id'      => 'required|integer|exists:event_occurrences,id',
            'team_id'            => 'required|integer|exists:event_teams,id',
            'original_player_id' => 'required|integer|exists:users,id',
        ]);

        $reqTeam = EventTeam::with('event')->findOrFail($data['team_id']);
        if ($reqTeam->event) {
            $issues = app(\App\Services\MemberEligibilityService::class)->checkMember($request->user(), $reqTeam->event);
            if ($issues) {
                return back()->withErrors(['substitute' => implode('; ', $issues)]);
            }
        }

        $this->service->requestJoinAsSubstitute(
            $league->id,
            (int) $data['occurrence_id'],
            (int) $data['team_id'],
            (int) $data['original_player_id'],
            (int) auth()->id(),
            'reserve',
        );

        return back()->with('success', __('tournaments.substitution_request_sent'));
    }

    /**
     * Подтверждение замены второй стороной.
     */
    public function confirm(Request $request, TeamSubstitution $substitution): RedirectResponse
    {
        $userId = (int) auth()->id();
        $captainId = (int) ($substitution->team?->captain_user_id ?? 0);

        if ($userId !== $captainId && $userId !== (int) $substitution->substitute_player_id) {
            abort(403);
        }

        $this->service->confirm($substitution, $userId);

        return back()->with('success', __('tournaments.substitution_confirmed'));
    }

    /**
     * Отмена замены.
     */
    public function cancel(Request $request, TeamSubstitution $substitution): RedirectResponse
    {
        $userId = (int) auth()->id();
        $captainId = (int) ($substitution->team?->captain_user_id ?? 0);

        if ($userId !== $captainId && $userId !== (int) $substitution->substitute_player_id) {
            abort(403);
        }

        $this->service->cancel($substitution);

        return back()->with('success', __('tournaments.substitution_cancelled'));
    }
}
