<?php

namespace App\Http\Controllers;

use App\Services\EventIndexService;
use Illuminate\Http\Request;

/**
 * «Игры рядом со мной» (радар на /events): список ближайших игр по расстоянию.
 * Координаты приходят POST-ом, округляются до ~1 км (0.01°), нигде не сохраняются и не логируются; в URL их нет.
 */
class EventsNearbyController extends Controller
{
    public function list(Request $request, EventIndexService $svc)
    {
        $data = $request->validate([
            'lat'       => ['required', 'numeric', 'between:-90,90'],
            'lng'       => ['required', 'numeric', 'between:-180,180'],
            'direction' => ['nullable', 'string', 'max:10'],
            'format'    => ['nullable', 'string', 'max:40'],
            'level'     => ['nullable', 'integer', 'min:0', 'max:20'],
            'location'  => ['nullable', 'string', 'max:120'],
            'date'      => ['nullable', 'date_format:Y-m-d'],
        ]);

        // грубо, ~1 км
        $lat = round((float) $data['lat'], 2);
        $lng = round((float) $data['lng'], 2);

        $res = $svc->nearby(
            $request->user(), $lat, $lng,
            (string) ($data['direction'] ?? ''), (string) ($data['format'] ?? ''),
            isset($data['level']) && $data['level'] !== '' ? (int) $data['level'] : null,
            trim((string) ($data['location'] ?? '')),
            50, 30,
            isset($data['date']) && $data['date'] !== '' ? (string) $data['date'] : null
        );

        $html = view('events._nearby_cards', ['occurrences' => $res['occurrences'], 'card' => $res['card']])->render();

        return response()->json(['ok' => true, 'count' => $res['occurrences']->count(), 'html' => $html])
            ->header('Cache-Control', 'no-store, private');
    }
}
