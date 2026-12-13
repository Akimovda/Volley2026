<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\OrgRatingsService;
use App\Services\PlayerRatingService;
use App\Services\RatingAdjustAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** «Игроки без подтверждения»: организатор/помощник с правом can_adjust_rating (и админ) подтверждают рейтинг по одному. */
class OrgRatingsController extends Controller
{
    private const PER_PAGE = 30;

    private function authorizeActor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor && ($actor->isAdmin() || RatingAdjustAccess::organizerIds($actor)), 403);

        return $actor;
    }

    public function index(Request $request)
    {
        $actor = $this->authorizeActor($request);
        $dir = in_array($request->query('dir'), ['classic', 'beach'], true) ? $request->query('dir') : '';
        $q = trim((string) $request->query('q', ''));

        $rows = OrgRatingsService::rows($actor, $dir ?: null, $q);
        $page = max(1, (int) $request->query('page', 1));
        $pager = new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, [
            'path' => route('org.ratings'), 'query' => array_filter(['dir' => $dir, 'q' => $q]),
        ]);

        return view('dashboard.org_ratings', ['rows' => $pager, 'dir' => $dir, 'q' => $q]);
    }

    public function confirm(Request $request)
    {
        $actor = $this->authorizeActor($request);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'direction' => ['required', 'in:classic,beach']]);
        $player = User::query()->findOrFail((int) $data['user_id']);
        abort_unless(RatingAdjustAccess::canConfirm($actor, $player), 403);

        $id = PlayerRatingService::confirm($player, $data['direction'], $actor);
        OrgRatingsService::forget($actor);

        return response()->json([
            'ok' => $id !== null, 'adjustment_id' => $id,
            'name' => trim($player->last_name . ' ' . $player->first_name),
        ]);
    }

    /** Отмена только что сделанного подтверждения (15 минут, только своё). */
    public function undo(Request $request)
    {
        $actor = $this->authorizeActor($request);
        $data = $request->validate(['adjustment_id' => ['required', 'integer']]);
        try {
            PlayerRatingService::revert((int) $data['adjustment_id'], $actor);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
        OrgRatingsService::forget($actor);

        return response()->json(['ok' => true]);
    }
}
