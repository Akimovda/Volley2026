<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\PlayerRatingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/** Журнал правок рейтинга игрока: видят только организаторы (edit-player-levels) и админ; откат — только админ. */
class PlayerRatingAdjustmentController extends Controller
{
    public function history(Request $request, User $user)
    {
        abort_unless(Gate::forUser($request->user())->allows('edit-player-levels', $user), 403);

        return view('user.rating_history', [
            'user' => $user,
            'rows' => PlayerRatingService::history($user),
        ]);
    }

    public function revert(Request $request, int $adjustment)
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            PlayerRatingService::revert($adjustment, $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['rating' => $e->getMessage()]);
        }

        return back()->with('status', __('levelscheme.rating_reverted'));
    }
}
