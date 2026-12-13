<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Геопозиция игрока для «рядом» (приглашения). Только при включённом согласии users.geo_sharing.
 * Координаты приходят POST-ом (не в URL), на сервере округляются до 0.01° (~1 км), нигде не логируются.
 */
class ProfileGeoController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);

        if (!config('geo.sharing_enabled') || !$user->geo_sharing) {
            return response()->json(['ok' => false], 403);
        }

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        DB::table('user_geo')->upsert([[
            'user_id' => $user->id,
            'lat' => round((float) $data['lat'], 2),
            'lng' => round((float) $data['lng'], 2),
            'updated_at' => now(),
        ]], ['user_id'], ['lat', 'lng', 'updated_at']);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);
        DB::table('user_geo')->where('user_id', $user->id)->delete();

        return response()->json(['ok' => true]);
    }
}
