<?php

namespace App\Http\Controllers;

use App\Models\PlayerFollow;
use App\Models\PremiumAutoBooking;
use App\Services\PremiumService;
use Illuminate\Http\Request;

class PremiumSettingsController extends Controller
{
    public function edit(Request $request)
    {
        $user = $request->user();
        $sub  = app(PremiumService::class)->getActive($user);

        if (!$sub) {
            return redirect()->route('premium.index')
                ->with('error', __('У вас нет активной Premium-подписки.'));
        }

        // Список игроков, за которыми следит пользователь
        $follows = PlayerFollow::where('follower_user_id', $user->id)
            ->with('followed:id,first_name,last_name,name,avatar_media_id')
            ->get();

        // Друзья для добавления новой подписки (исключая уже отслеживаемых)
        $followedIds = $follows->pluck('followed_user_id')->toArray();
        $friends = $user->friends()
            ->whereNotIn('users.id', $followedIds)
            ->select('users.id', 'users.first_name', 'users.last_name', 'users.name')
            ->get();

        // Джобы авто-записи на мероприятия
        $autoBookings = PremiumAutoBooking::where('user_id', $user->id)
            ->with('event.location')
            ->orderByDesc('id')
            ->get();
        $autoBookingsMax = \App\Http\Controllers\PremiumAutoBookingController::MAX_JOBS;

        return view('premium.settings', compact('sub', 'follows', 'friends', 'autoBookings', 'autoBookingsMax'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $sub  = app(PremiumService::class)->getActive($user);

        if (!$sub) {
            return redirect()->route('premium.index')
                ->with('error', __('У вас нет активной Premium-подписки.'));
        }

        $__fields = ['notify_classic_rating_min', 'notify_classic_rating_max', 'notify_beach_rating_min', 'notify_beach_rating_max'];
        foreach ($__fields as $__f) {
            if ($request->exists($__f)) {
                $__p = \App\Services\RatingRangeService::parseInput($request->input($__f));
                if ($__p !== false) {
                    $request->merge([$__f => $__p]);
                }
            }
        }

        $request->validate([
            'weekly_digest'       => 'boolean',
            'notify_classic_rating_min' => ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/'],
            'notify_classic_rating_max' => ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/', 'gte:notify_classic_rating_min'],
            'notify_beach_rating_min'   => ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/'],
            'notify_beach_rating_max'   => ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/', 'gte:notify_beach_rating_min'],
            'hide_from_followers' => 'boolean',
        ]);

        $sub->update([
            'weekly_digest'       => $request->boolean('weekly_digest'),
            'notify_classic_rating_min' => $request->input('notify_classic_rating_min') ?: null,
            'notify_classic_rating_max' => $request->input('notify_classic_rating_max') ?: null,
            'notify_beach_rating_min'   => $request->input('notify_beach_rating_min') ?: null,
            'notify_beach_rating_max'   => $request->input('notify_beach_rating_max') ?: null,
            'hide_from_followers' => $request->boolean('hide_from_followers'),
        ]);

        return back()->with('status', __('✅ Настройки уведомлений сохранены.'));
    }
}
