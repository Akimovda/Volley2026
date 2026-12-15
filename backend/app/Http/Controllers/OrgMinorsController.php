<?php

namespace App\Http\Controllers;

use App\Models\OrganizerMinorApproval as Approval;
use App\Models\User;
use App\Services\MinorsAccessService;
use Illuminate\Http\Request;

/**
 * Кабинет организатора → «Подростки»: «Ждут решения» (запросы на взрослые мероприятия при политике «с одобрения») и «Одобренные». Доступно организатору, его помощникам и админу; НЕ закрыто за Organizer Pro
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
        $approved = Approval::query()->with('user')
            ->whereIn('organizer_id', $orgIds)->where('status', Approval::APPROVED)->orderBy('decided_at', 'desc')->get();

        return view('dashboard.org_minors', [
            'requests' => $requests,
            'approved' => $approved,
            'waitCount' => $requests->count(),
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

    private function back(string $what)
    {
        \Illuminate\Support\Facades\Cache::forget('minors_pending:' . auth()->id());

        return redirect()->route('org.minors')->with('status', __('levelscheme.minors_done_' . $what));
    }
}
