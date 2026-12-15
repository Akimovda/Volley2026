<?php

namespace App\Console\Commands;

use App\Services\MinorsAccessService;
use App\Services\UserNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Отметьте, кто играл — это поможет рейтингу»: одно уведомление каждому организатору (и помощникам) мероприятий с запасными —
 * со ссылками на форму «Кто играл» по каждому его мероприятию. Без --send только печатает тексты (кому, что). --remind — напоминание
 * 20.12 только по мероприятиям без единой отметки. Без повторов (таблица played_reserve_notices).
 */
class PlayedReserveAnnounce extends Command
{
    protected $signature = 'matches:played-reserve-announce {--send : отправить (иначе только показать тексты)} {--remind : напоминание по мероприятиям без отметок} {--events=395,408,404,398,388,439,429,422,428,402,445}';
    protected $description = 'Уведомление организаторам мероприятий с запасными: отметьте, кто играл';

    public function handle(): int
    {
        $remind = (bool) $this->option('remind'); $kind = $remind ? 'remind' : 'first';
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('events')))));
        $events = DB::table('events')->whereIn('id', $ids)->get(['id', 'title', 'organizer_id', 'starts_at'])->keyBy('id');
        $byOrg = [];
        foreach ($ids as $id) {
            $e = $events->get($id);
            if (!$e) continue;
            // по каждому occurrence, где есть завершённые матчи: своя ссылка и дата
            $occ = DB::table('tournament_stages as s')->leftJoin('event_occurrences as o', 'o.id', '=', 's.occurrence_id')
                ->where('s.event_id', $id)->whereExists(fn ($q) => $q->select(DB::raw(1))->from('tournament_matches as m')->whereColumn('m.stage_id', 's.id')->where('m.status', 'completed'))
                ->groupBy('s.occurrence_id', 'o.starts_at')->get(['s.occurrence_id', DB::raw('COALESCE(o.starts_at, \'' . $e->starts_at . '\') as starts')]);
            foreach ($occ as $o) {
                $marks = DB::table('match_played_marks as k')->join('tournament_matches as m', 'm.id', '=', 'k.match_id')->join('tournament_stages as s', 's.id', '=', 'm.stage_id')
                    ->where('s.event_id', $id)->when($o->occurrence_id, fn ($q) => $q->where('s.occurrence_id', $o->occurrence_id))->exists();
                if ($remind && $marks) continue;
                $url = route('tournament.played', ['event' => $id] + ($o->occurrence_id ? ['occurrence' => $o->occurrence_id] : []));
                $byOrg[$e->organizer_id][] = ['title' => $e->title, 'date' => \Illuminate\Support\Carbon::parse($o->starts)->setTimezone('Europe/Moscow')->format('d.m.Y'), 'url' => $url, 'id' => $id];
            }
        }
        $svc = app(UserNotificationService::class); $n = 0;
        foreach ($byOrg as $orgId => $items) {
            $lines = array_map(fn ($i) => "• {$i['title']} ({$i['date']}) — {$i['url']}", $items);
            $title = $remind ? 'Напоминание: отметьте, кто играл' : 'Отметьте, кто играл — это поможет рейтингу';
            $body = $remind
                ? "Напоминаем: по этим мероприятиям ещё нет отметок, кто играл. Рейтинг считается только по тем, кто был на площадке — отметьте, пожалуйста, до 21 декабря:\n" . implode("\n", $lines) . "\nСпасибо!"
                : "Мы запускаем новый расчёт рейтинга: он учитывает только тех, кто был на площадке. В ваших турнирах были запасные — отметьте, пожалуйста, кто играл в каждом матче, это займёт минут 10–15 — на каждой странице есть кнопка «Тот же состав во всех матчах команды». До 21 декабря:\n" . implode("\n", $lines) . "\nСпасибо!";
            $deciders = MinorsAccessService::deciderIds((int) $orgId);
            $this->line("— организатор #$orgId; получатели: " . implode(', ', $deciders) . "\n$title\n$body\n");
            if (!$this->option('send')) continue;
            foreach ($deciders as $uid) {
                $new = DB::table('played_reserve_notices')->insertOrIgnore(['user_id' => $uid, 'kind' => $kind, 'event_ids' => json_encode(array_column($items, 'id')), 'sent_at' => now()]);
                if (!$new) continue;   // уже отправляли
                try {
                    $svc->create(userId: $uid, type: 'match_played_ask', title: $title, body: $body,
                        payload: ['button_text' => 'Отметить, кто играл', 'button_url' => $items[0]['url']], channels: ['in_app', 'telegram', 'vk', 'max']);
                    $n++;
                } catch (\Throwable $e) {
                    Log::warning('played reserve announce #' . $uid . ': ' . $e->getMessage());
                }
            }
        }
        $this->info(($this->option('send') ? 'Отправлено уведомлений: ' : 'Организаторов: ') . ($this->option('send') ? $n : count($byOrg)));

        return self::SUCCESS;
    }
}
