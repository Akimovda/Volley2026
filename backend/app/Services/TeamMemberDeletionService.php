<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Удаление аккаунта и составы турнирных команд (event_team_members):
 *  - мероприятие прошло/отменено — строка остаётся, в meta ставится user_deleted_at (в списке «Игрок удалён»);
 *  - впереди, команда одобрена — отметка в meta + уведомление капитану и организатору «нужна замена»
 *    (капитан удалился — только организатору, вариант «нужен новый капитан»);
 *  - черновик/неподтверждённый (команда не одобрена или участник не подтверждён) — строка удаляется + уведомление капитану.
 */
class TeamMemberDeletionService
{
    public function handle(int $userId, string $playerName): array
    {
        $res = ['kept_past' => 0, 'marked_upcoming' => 0, 'removed' => 0];

        $rows = DB::table('event_team_members as m')
            ->join('event_teams as t', 't.id', '=', 'm.event_team_id')
            ->leftJoin('event_occurrences as o', 'o.id', '=', 't.occurrence_id')
            ->where('m.user_id', $userId)
            ->get(['m.id as mid', 'm.confirmation_status', 'm.meta', 'm.payment_id', 't.id as team_id', 't.name as team_name', 't.status as team_status',
                't.event_id', 't.occurrence_id', 't.captain_user_id', 'o.starts_at', 'o.cancelled_at', 'o.timezone as occ_tz']);

        foreach ($rows as $r) {
            try {
                $this->one($userId, $playerName, $r, $res);
            } catch (\Throwable $e) {
                Log::warning('team member deletion handling failed', ['user_id' => $userId, 'member_id' => $r->mid, 'error' => $e->getMessage()]);
            }
        }

        return $res;
    }

    private function one(int $userId, string $player, object $r, array &$res): void
    {
        $past = $r->starts_at === null
            || $r->cancelled_at !== null
            || \Illuminate\Support\Carbon::parse($r->starts_at, 'UTC')->isPast();

        $meta = is_string($r->meta) ? (json_decode($r->meta, true) ?: []) : (array) ($r->meta ?? []);
        $mark = array_merge($meta, ['user_deleted_at' => now()->toIso8601String()]);

        if ($past) {
            DB::table('event_team_members')->where('id', $r->mid)->update(['meta' => json_encode($mark), 'updated_at' => now()]);
            $res['kept_past']++;

            return;
        }

        $approved = $r->team_status === 'approved' && $r->confirmation_status === 'confirmed';

        if ($approved) {
            DB::table('event_team_members')->where('id', $r->mid)->update(['meta' => json_encode($mark), 'updated_at' => now()]);
            $res['marked_upcoming']++;
            $this->notifyReplacement($userId, $player, $r);

            return;
        }

        // Строка с платежом не удаляется (возвраты — по обычному процессу организатора): только отметка + уведомление капитану
        if (!empty($r->payment_id)) {
            DB::table('event_team_members')->where('id', $r->mid)->update(['meta' => json_encode($mark), 'updated_at' => now()]);
        } else {
            DB::table('event_team_members')->where('id', $r->mid)->delete();
        }
        $res['removed']++;
        if ((int) $r->captain_user_id !== $userId) {
            $this->send((int) $r->captain_user_id, 'removed', $player, $r);
        }
    }

    private function notifyReplacement(int $userId, string $player, object $r): void
    {
        $organizerId = (int) DB::table('events')->where('id', $r->event_id)->value('organizer_id');
        $captainDeleted = (int) $r->captain_user_id === $userId;

        if ($captainDeleted) {
            if ($organizerId) {
                $this->send($organizerId, 'org_captain', $player, $r);
            }

            return;
        }

        $this->send((int) $r->captain_user_id, 'captain', $player, $r);
        if ($organizerId && $organizerId !== (int) $r->captain_user_id) {
            $this->send($organizerId, 'organizer', $player, $r);
        }
    }

    /** $kind: captain | organizer | org_captain | removed */
    private function send(int $toUserId, string $kind, string $player, object $r): void
    {
        $to = User::query()->find($toUserId);
        if (!$to) {
            return;
        }
        $loc = $to->locale === 'en' ? 'en' : 'ru';
        $event = DB::table('events')->where('id', $r->event_id)->first(['title', 'timezone']);
        $tz = $r->occ_tz ?: ($event->timezone ?? 'UTC') ?: 'UTC';
        $date = $r->starts_at ? \Illuminate\Support\Carbon::parse($r->starts_at, 'UTC')->setTimezone($tz)->format('d.m') : '';
        $rep = ['player' => $player, 'team' => (string) $r->team_name, 'event' => (string) ($event->title ?? ''), 'date' => $date];

        try {
            app(UserNotificationService::class)->create(
                userId: $toUserId,
                type: 'team_member_deleted',
                title: __('teamdeleted.title_' . $kind, [], $loc),
                body: __('teamdeleted.body_' . $kind, $rep, $loc),
                payload: [
                    'event_id'      => (int) $r->event_id,
                    'occurrence_id' => $r->occurrence_id ? (int) $r->occurrence_id : null,
                    'team_id'       => (int) $r->team_id,
                    'kind'          => $kind,
                ],
                channels: ['in_app', 'telegram', 'vk', 'max', 'push'],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
