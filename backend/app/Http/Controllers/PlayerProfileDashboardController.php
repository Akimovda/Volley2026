<?php

namespace App\Http\Controllers;

use App\Services\PlayerDashboardService;
use Illuminate\Http\Request;

/** «Профиль игрока» — дашборд /profile (рейтинг, приглашения, события на 7 дней, плитки). */
class PlayerProfileDashboardController extends Controller
{
    public function show(Request $request, PlayerDashboardService $service)
    {
        $user = $request->user();

        return view('profile.dashboard', ['user' => $user, 'd' => $service->build($user)]);
    }
}
