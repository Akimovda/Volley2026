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
        abort_unless(Gate::forUser($request->user())->allows('edit-player-levels'), 403);

        $direction = $request->validate(['direction' => ['required', 'in:classic,beach']])['direction'];
        $col = $direction . '_level';

        if ($user->{$col} !== null) {
            $user->forceFill([
                $col . '_confirmed_at' => now(),
                $col . '_confirmed_by' => $request->user()->id,
            ])->save();
        }

        return back()->with('status', __('levelscheme.confirmed'));
    }
}
