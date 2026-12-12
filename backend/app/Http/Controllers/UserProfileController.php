<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        $deletionDelay = (int) getAppSetting('account_deletion_delay_seconds', 30);

        return view('profile.settings', [
            'request'                       => $request,
            'user'                          => $user,
            'deletionDelay'                 => $deletionDelay,
            'notifyPlayerRegistrations'     => (bool) ($user->notify_player_registrations ?? false),
        ]);
    }
}
