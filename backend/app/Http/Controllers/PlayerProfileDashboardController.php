<?php

namespace App\Http\Controllers;

use App\Services\PlayerDashboardService;
use App\Services\PlayerRatingChartService;
use Illuminate\Http\Request;

/** «Профиль игрока» — дашборд /profile (рейтинг, приглашения, события на 7 дней, плитки). */
class PlayerProfileDashboardController extends Controller
{
    public function show(Request $request, PlayerDashboardService $service)
    {
        $user = $request->user();

        return view('profile.dashboard', ['user' => $user, 'd' => $service->build($user)]);
    }

    /** JSON для окна с графиком рейтинга (тап по карточке рейтинга на дашборде): готовый HTML + данные для Chart.js. */
    public function ratingChart(Request $request, PlayerDashboardService $dash, PlayerRatingChartService $chart)
    {
        $user = $request->user();
        $dir = $request->query('dir') === 'beach' ? 'beach' : 'classic';
        $card = $dash->rating($user, $dir, level_terminology_scope_for_user($user));
        abort_if($card === null, 404);

        $data = $chart->build($user, $dir);
        $html = view('profile._rating_chart', [
            'card'     => $card,
            'dir'      => $dir,
            'data'     => $data,
            'nearby'   => $data['games'] === 0 ? $chart->nearbyTournaments($user, $dir) : [],
        ])->render();

        return response()->json(['html' => $html, 'chart' => $data])->header('Cache-Control', 'no-store');
    }
}
