<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\EventAccessService;
use App\Services\MatchPlayedService;
use Illuminate\Http\Request;

/** Страница «Кто играл»: состав обеих команд галочками по всем матчам мероприятия (ссылка из уведомления после мероприятия). */
class MatchPlayedController extends Controller
{
    private function authorizeManage(Request $request, Event $event): void
    {
        $user = $request->user();
        if (!$user || !app(EventAccessService::class)->canManageEvent($user, (int) $event->organizer_id)) {
            abort(403, __('Нет прав на управление турниром.'));
        }
    }

    public function show(Request $request, Event $event)
    {
        $this->authorizeManage($request, $event);
        $occurrenceId = $request->integer('occurrence') ?: null;
        $matches = MatchPlayedService::matchesOf($event->id, $occurrenceId);
        $state = MatchPlayedService::formState($matches);
        $setsState = MatchPlayedService::formSetsState($matches);
        $rosters = [];
        foreach ($matches as $m) {
            foreach ([$m->team_home_id, $m->team_away_id] as $tid) $rosters[$tid] ??= MatchPlayedService::roster((int) $tid);
        }
        $auto = MatchPlayedService::autoKnownTeams($matches);   // [match][team] => N: состав известен автоматически (заявка ≤ формата)
        $protocol = MatchPlayedService::protocolKnownTeams($matches);   // [match][team] => N: состав из live-протокола
        $pending = $matches->filter(fn ($m) => !MatchPlayedService::isKnown($m))->pluck('id')->all();

        return view('tournaments.played', compact('event', 'occurrenceId', 'matches', 'state', 'setsState', 'rosters', 'pending', 'auto', 'protocol'));
    }

    public function save(Request $request, Event $event)
    {
        $this->authorizeManage($request, $event);
        $occurrenceId = $request->integer('occurrence') ?: null;
        $n = app(MatchPlayedService::class)->saveMany($event->id, $occurrenceId, (array) $request->input('m', []), $request->user()->id, (array) $request->input('ms', []), (array) $request->input('by_set', []));

        return redirect()->route('tournament.played', ['event' => $event->id, 'occurrence' => $occurrenceId])
            ->with('success', $n ? __('tournaments.played_saved') : __('tournaments.played_none'));
    }
}
