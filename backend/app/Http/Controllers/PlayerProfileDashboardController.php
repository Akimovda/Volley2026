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

    /** История рейтинга /profile/rating: график 1.00–7.00, лента изменений, «Как поднять рейтинг». ?dir=classic|beach. */
    public function rating(Request $request, PlayerDashboardService $dash, PlayerRatingChartService $chart)
    {
        $user = $request->user();
        $scope = level_terminology_scope_for_user($user);
        $cards = ['classic' => $dash->rating($user, 'classic', $scope), 'beach' => $dash->rating($user, 'beach', $scope)];
        $dir = $request->query('dir');
        if (!in_array($dir, ['classic', 'beach'], true) || $cards[$dir] === null) {
            $dir = $cards['classic'] !== null ? 'classic' : ($cards['beach'] !== null ? 'beach' : 'classic');
        }

        $data = $cards[$dir] ? $chart->build($user, $dir) : null;
        if ($data) {   // на странице истории — вся шкала 1.00–7.00
            $data['y_min'] = 1.0;
            $data['y_max'] = 7.0;
            $data['y_step'] = 1.0;
        }

        return view('profile.rating', [
            'user'     => $user,
            'dir'      => $dir,
            'cards'    => $cards,
            'card'     => $cards[$dir],
            'data'     => $data,
            'timeline' => $cards[$dir] ? $chart->timeline($user, $dir) : [],
            'raise'    => $cards[$dir] ? $chart->raiseOptions($user, $dir) : ['tournaments' => [], 'games' => []],
        ]);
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
