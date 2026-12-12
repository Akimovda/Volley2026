<?php

namespace App\Http\Controllers;

use App\Models\OrganizerMinorApproval as Approval;
use App\Models\User;
use App\Services\MinorsAccessService;
use App\Services\PlayerRatingService;
use Illuminate\Http\Request;

/**
 * Кабинет организатора → «Подростки»: «Ждут решения» (запросы на взрослые мероприятия + неподтверждённые уровни выше
 * «Средний») и «Одобренные». Доступно организатору, его помощникам и админу; НЕ закрыто за Organizer Pro
 * (иначе запросы подростков некому разбирать).
 */
class OrgMinorsController extends Controller
{
    public function index(Request $request)
    {
        $actor = $request->user();
        $orgIds = MinorsAccessService::organizerIdsFor($actor);
        abort_if(empty($orgIds), 403);

        $requests = Approval::query()->with(['user', 'requestedEvent'])
            ->whereIn('organizer_id', $orgIds)->where('status', Approval::PENDING)->orderBy('updated_at', 'desc')->get();
        $levels = MinorsAccessService::unconfirmedLevels($orgIds);
        $adults = MinorsAccessService::unconfirmedAdultLevels($orgIds);
        $approved = Approval::query()->with('user')
            ->whereIn('organizer_id', $orgIds)->where('status', Approval::APPROVED)->orderBy('decided_at', 'desc')->get();

        return view('dashboard.org_minors', [
            'requests' => $requests,
            'levels' => $levels,
            'approved' => $approved,
            'adults' => $adults,
            'waitCount' => $requests->count() + $levels->count() + $adults->count(),
        ]);
    }

    public function approve(Request $request, Approval $approval, MinorsAccessService $svc)
    {
        $svc->approve($approval, $request->user());

        return $this->back('approved');
    }

    public function reject(Request $request, Approval $approval, MinorsAccessService $svc)
    {
        $svc->reject($approval, $request->user());

        return $this->back('rejected');
    }

    public function revoke(Request $request, Approval $approval, MinorsAccessService $svc)
    {
        $svc->revoke($approval, $request->user());

        return $this->back('revoked');
    }

    /** «Подтвердить» уровень прямо в строке — тот же сервис и журнал, что кнопка в профиле. */
    public function confirmLevel(Request $request)
    {
        $data = $request->validate(['user_id' => 'required|integer', 'direction' => 'required|in:classic,beach']);
        $actor = $request->user();
        $orgIds = MinorsAccessService::organizerIdsFor($actor);
        abort_if(empty($orgIds), 403);

        // подтверждать можно только тех, кто в списке этого организатора
        $row = MinorsAccessService::unconfirmedLevels($orgIds)->merge(MinorsAccessService::unconfirmedAdultLevels($orgIds))
            ->first(fn ($r) => (int) $r->user->id === (int) $data['user_id'] && $r->direction === $data['direction']);
        abort_unless($row, 404);
        abort_unless(\Illuminate\Support\Facades\Gate::forUser($actor)->allows('edit-player-levels', $row->user), 403);

        PlayerRatingService::confirm($row->user, $data['direction'], $actor);

        return $this->back('confirmed');
    }

    private function back(string $what)
    {
        \Illuminate\Support\Facades\Cache::forget('minors_pending:' . auth()->id());

        return redirect()->route('org.minors')->with('status', __('levelscheme.minors_done_' . $what));
    }
}
