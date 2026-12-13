<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Services\InviteCandidatesService;
use Illuminate\Http\Request;

/** Окно «Пригласить игроков»: список кандидатов (AJAX, HTML-строки). */
class EventInviteWindowController extends Controller
{
    public function list(Request $request, Event $event, InviteCandidatesService $svc)
    {
        $user = $request->user();
        abort_unless($user, 401);

        $data = $request->validate([
            'occurrence_id' => ['required', 'integer', 'min:1'],
            'radius'        => ['nullable', 'integer', 'min:1', 'max:' . InviteCandidatesService::MAX_RADIUS],
            'q'             => ['nullable', 'string', 'max:60'],
            'city'          => ['nullable', 'integer', 'min:1'],
            'geo_only'      => ['nullable', 'boolean'],
        ]);

        $occ = EventOccurrence::query()->where('id', (int) $data['occurrence_id'])->where('event_id', $event->id)->firstOrFail();
        abort_unless(InviteCandidatesService::canInvite($user, $event, $occ), 403);
        abort_if($occ->cancelled_at !== null || ($occ->starts_at && $occ->starts_at->isPast()), 422);

        $event->loadMissing('location');
        // city: параметр есть, но пуст — «Любой город» (×); параметра нет — город площадки по умолчанию
        $opts = ['geo_only' => (bool) ($data['geo_only'] ?? false)];
        if ($request->has('city')) {
            $opts['city'] = !empty($data['city']) ? (int) $data['city'] : null;
        }
        $items = $svc->candidates($event, $occ, $user, (int) ($data['radius'] ?? InviteCandidatesService::DEFAULT_RADIUS), trim((string) ($data['q'] ?? '')), null, $opts);
        $left = $svc->limitsLeft($user, $event, $occ);
        $dir = ($event->direction ?? 'classic') === 'beach' ? 'beach' : 'classic';

        return response()->json([
            'ok' => true,
            'count' => $items->count(),
            'left' => min($left['game'], $left['day']),
            'html' => view('events.show._invite_rows', [
                'items' => $items,
                'dir' => $dir,
                'scope' => function_exists('level_terminology_scope_for_event') ? level_terminology_scope_for_event($event) : 'standard',
            ])->render(),
        ]);
    }
}
