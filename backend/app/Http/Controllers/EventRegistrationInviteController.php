<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\User;
use App\Services\InviteCandidatesService;
use App\Services\UserNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventRegistrationInviteController extends Controller
{
    public function __construct(
        private UserNotificationService $notificationService
    ) {}

    public function store(Request $request, Event $event): \Illuminate\Http\RedirectResponse
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login');
        }

        $data = $request->validate([
            'to_user_ids'   => ['required', 'array', 'min:1', 'max:20'],
            'to_user_ids.*' => ['integer', 'min:1'],
            'occurrence_id' => ['required', 'integer', 'min:1'],
        ]);

        $occurrenceId = (int) $data['occurrence_id'];
        $toUserIds    = array_unique(array_map('intval', $data['to_user_ids']));

        $occurrence = EventOccurrence::query()
            ->where('id', $occurrenceId)
            ->where('event_id', (int) $event->id)
            ->first();

        if (!$occurrence) {
            return back()->with('error', __('Occurrence не найден.'));
        }

        $event->loadMissing('location');

        // Приглашать может записанный участник, организатор или тренер; игра ещё не началась и не отменена
        if (!InviteCandidatesService::canInvite($user, $event, $occurrence)) {
            return back()->with('error', __('invite_window.not_allowed'));
        }
        if ($occurrence->cancelled_at !== null || ($occurrence->starts_at && $occurrence->starts_at->isPast())) {
            return back()->with('error', __('invite_window.not_allowed'));
        }

        $svc = app(InviteCandidatesService::class);
        // Повторный отбор тем же правилом, что в окне (допуск по рейтингу/полу/возрасту, MinorsAccess, исключения, accept_invites)
        $allowed = $svc->candidates($event, $occurrence, $user, InviteCandidatesService::MAX_RADIUS, '', $toUserIds)
            ->keyBy(fn ($it) => (int) $it['user']->id);

        $eventUrl = route('events.show', [
            'event'      => (int) $event->id,
            'occurrence' => $occurrenceId,
        ]);

        if (!empty($event->is_private) && !empty($event->public_token)) {
            $eventUrl = route('events.public', ['token' => $event->public_token]);
        }

        $left = $svc->limitsLeft($user, $event, $occurrence);
        $isMgr = InviteCandidatesService::isManager($user, $event);
        $sent    = 0;
        $skipped = [];
        $errors  = [];

        foreach ($toUserIds as $toUserId) {
            if ($toUserId === (int) $user->id) {
                continue;
            }
            $it = $allowed->get($toUserId);
            if (!$it) {
                $skipped[] = __('invite_window.not_allowed');
                continue;
            }
            if ($left['game'] <= 0) {
                $skipped[] = __('invite_window.limit_game', ['n' => $isMgr ? InviteCandidatesService::LIMIT_GAME_MGR : InviteCandidatesService::LIMIT_GAME]);
                break;
            }
            if ($left['day'] <= 0) {
                $skipped[] = __('invite_window.limit_day');
                break;
            }
            if (InviteCandidatesService::recipientToday($toUserId) >= InviteCandidatesService::LIMIT_RECIPIENT_DAY) {
                $skipped[] = __('invite_window.recipient_limit');
                continue;
            }

            // Запись об приглашении (unique occurrence+получатель — защита от двойной отправки)
            $inserted = DB::table('event_invites')->insertOrIgnore([
                'event_id' => (int) $event->id, 'occurrence_id' => $occurrenceId, 'from_user_id' => (int) $user->id, 'to_user_id' => $toUserId,
                'source' => $it['source'], 'grants_admission' => (bool) ($it['grants'] ?? false), 'status' => 'sent', 'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if (!$inserted) {
                continue;
            }

            try {
                $this->notificationService->createEventInviteNotification(
                    toUserId:     $toUserId,
                    fromUserId:   (int) $user->id,
                    eventId:      (int) $event->id,
                    occurrenceId: $occurrenceId,
                    eventTitle:   (string) $event->title,
                    eventUrl:     $eventUrl,
                );
                $sent++;
                $left['game']--;
                $left['day']--;
            } catch (\Throwable $e) {
                report($e);
                $errors[] = '#' . $toUserId . ': ' . $e->getMessage();
            }
        }

        $parts = [];

        if ($sent > 0) {
            $parts[] = '✅ ' . __('invite_window.sent', ['n' => $sent]);
        }

        if (!empty($skipped)) {
            $parts = array_merge($parts, $skipped);
        }

        if (!empty($errors)) {
            $parts[] = 'Ошибки: ' . implode('; ', $errors);
        }

        if ($sent === 0 && empty($skipped)) {
            return back()->with('error', __('Не удалось отправить ни одного приглашения.'));
        }

        return back()->with('status', implode(' ', $parts));
    }
}