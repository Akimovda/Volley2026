<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * «Подтвердить уровень» подростка (решение 11.12, вариант Б): организатор/админ (edit-player-levels) одной кнопкой
 * снимает «ждёт подтверждения» — с этого момента уровень учитывается в допуске как есть.
 */
class PlayerLevelConfirmController extends Controller
{
    public function __invoke(Request $request, User $user)
    {
        abort_unless(\App\Services\RatingAdjustAccess::canConfirm($request->user(), $user), 403);

        $direction = $request->validate(['direction' => ['required', 'in:classic,beach']])['direction'];
        \App\Services\PlayerRatingService::confirm($user, $direction, $request->user());

        return back()->with('status', __('levelscheme.confirmed'));
    }
}
