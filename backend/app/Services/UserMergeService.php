<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MatchPlayerStats;
use App\Models\MatchSetLineup;
use App\Models\PlayerCareerStats;
use App\Models\PlayerOpponentStats;
use App\Models\PlayerPairStats;
use App\Models\PlayerTournamentStats;
use App\Models\TournamentSeasonStats;
use App\Models\User;
use App\Support\AdminAuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserMergeService
{
    /**
     * @return array{transferred: int, cancelled_conflicts: array<int, array{event_id:int, title:string, starts_at:string}>}
     */
    public function merge(User $primary, User $secondary, ?User $actor = null): array
    {
        if ($primary->id === $secondary->id) {
            throw new \InvalidArgumentException('Нельзя объединить аккаунт с самим собой.');
        }

        // Слияние в уже слитый или удалённый аккаунт запрещено: данные ушли бы в «мёртвую» цепочку (A→B, B→C)
        $primaryFresh = User::withTrashed()->find($primary->id);
        if (!$primaryFresh || $primaryFresh->trashed() || $primaryFresh->merged_into_user_id !== null) {
            throw new \InvalidArgumentException('Нельзя объединять в удалённый или уже объединённый аккаунт.');
        }

        $result = ['transferred' => 0, 'cancelled_conflicts' => []];

        DB::transaction(function () use ($primary, $secondary, $actor, &$result) {

            // 1. Провайдеры — уникальные поля: secondary теряет их ВСЕГДА (иначе soft-delete
            // secondary в конце merge() оставляет мёртвый provider id в БД — при попытке
            // повторного входа тем же провайдером новый User::save() падает на unique-индексе,
            // см. report/kernel_cleanup_recon.md). Перенос в primary — как раньше, только если
            // у него это поле пусто. Если у primary уже есть своё значение — provider id
            // secondary не теряется молча (как было до 2026-09-25, см.
            // report/account_links_audit_2026-09-25.md), а сохраняется как псевдоним в
            // account_links (user_id=primary, source='merge') — при повторном входе тем же
            // провайдером старый secondary-аккаунт корректно резолвится в primary.
            $uniqueProviderFields = ['telegram_id', 'vk_id', 'yandex_id', 'apple_id', 'google_id', 'max_user_id'];
            $providerNames = [
                'telegram_id' => 'telegram',
                'vk_id'       => 'vk',
                'yandex_id'   => 'yandex',
                'apple_id'    => 'apple',
                'google_id'   => 'google',
                'max_user_id' => 'max',
            ];
            $toNull = [];
            $transferredToPrimary = [];
            $movedToAccountLinks = [];
            foreach ($uniqueProviderFields as $f) {
                if (empty($secondary->$f)) {
                    continue;
                }
                $provider = $providerNames[$f];
                if (empty($primary->$f)) {
                    $primary->$f = $secondary->$f;
                    $transferredToPrimary[$provider] = (string) $secondary->$f;
                } else {
                    $this->upsertAccountLink($provider, (string) $secondary->$f, $primary->id, $secondary->id);
                    $movedToAccountLinks[$provider] = (string) $secondary->$f;
                }
                $toNull[$f] = null;
            }
            if (!empty($toNull)) {
                // Снимаем unique-значения у secondary до того как primary их получит
                DB::table('users')->where('id', $secondary->id)->update($toNull);
                foreach (array_keys($toNull) as $f) {
                    $secondary->$f = null;
                }
            }

            // Цепочка мержей: если secondary сам когда-то был primary для чужих псевдонимов
            // (account_links.user_id = secondary.id из более раннего merge), переносим их на
            // нового primary — иначе алиас осиротеет, указывая на мягко удалённого secondary.
            DB::table('account_links')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            // Каналы бот-уведомлений (не уникальны в БД, но по смыслу — один канал на
            // человека): перенос в primary, если у него пусто, иначе просто обнуляются у
            // secondary — без этого после merge уведомления продолжали бы уходить на chat_id
            // secondary, которого после soft-delete по факту больше нет как отдельного игрока.
            foreach (['telegram_notify_chat_id', 'vk_notify_user_id', 'max_chat_id'] as $f) {
                if (empty($secondary->$f)) {
                    continue;
                }
                if (empty($primary->$f)) {
                    $primary->$f = $secondary->$f;
                }
                $secondary->$f = null;
            }

            // Не-уникальные поля провайдеров
            foreach (['telegram_username', 'yandex_phone', 'telegram_phone', 'vk_phone'] as $f) {
                if (empty($primary->$f) && !empty($secondary->$f)) {
                    $primary->$f = $secondary->$f;
                }
            }

            // 2. Профиль — заполняем пустые поля из вторичного
            foreach (['phone', 'first_name', 'last_name', 'patronymic', 'birth_date', 'city_id', 'gender', 'height_cm'] as $f) {
                if (empty($primary->$f) && !empty($secondary->$f)) {
                    $primary->$f = $secondary->$f;
                }
            }
            $primary->save();

            // 2b. Рейтинг/уровень: берётся более надёжный источник (games > organizer > test > self > migration, при равенстве —
            // primary), вместе с source и подтверждением; смена пишется в журнал (action=set, meta.merge).
            // Журнал secondary переезжает на primary ДО записи строки о слиянии.
            \App\Services\PlayerRatingService::transferJournal($primary, $secondary);
            \App\Services\PlayerRatingService::applyMerge($primary, $secondary, $actor);

            // 2c. Голоса за уровень (user_level_votes): уникальность (voter_id, target_id, direction); при конфликте остаётся
            // голос primary, голоса primary ↔ secondary друг за друга удаляются («сам за себя»).
            $this->mergeLevelVotes($primary->id, $secondary->id);

            // 2d. История рейтинга OpenSkill (player_rating_history) — на primary.
            // Рейтинг по ОБЩЕЙ истории игр обеих учёток — полный пересчёт в очереди после коммита (в конце merge(), этап 5).
            DB::table('player_rating_history')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);
            // 2e. Одобрения подростков организаторами — secondary → primary (при конфликте сильнее статус).
            \App\Services\MinorsAccessService::mergeUsers((int) $primary->id, (int) $secondary->id);
            // level_test_results к пользователю не привязана (только source/nickname) — переносить нечего.

            // 3. Регистрации — без дублей по occurrence
            $primaryOccurrences = DB::table('event_registrations')
                ->where('user_id', $primary->id)
                ->pluck('occurrence_id')
                ->toArray();

            // Фиксируем конфликтные будущие записи ПЕРЕД отменой
            $nowUtc = now('UTC');
            $conflictRows = DB::table('event_registrations as er')
                ->join('event_occurrences as eo', 'eo.id', '=', 'er.occurrence_id')
                ->join('events as e', 'e.id', '=', 'er.event_id')
                ->where('er.user_id', $secondary->id)
                ->whereIn('er.occurrence_id', $primaryOccurrences)
                ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
                ->where('eo.starts_at', '>', $nowUtc)
                ->select('er.occurrence_id', 'er.event_id', 'e.title', 'eo.starts_at', 'eo.timezone')
                ->get();

            foreach ($conflictRows as $row) {
                $tz = $row->timezone ?: 'UTC';
                $result['cancelled_conflicts'][] = [
                    'event_id'   => $row->event_id,
                    'title'      => $row->title ?? ('Мероприятие #' . $row->event_id),
                    'starts_at'  => \Carbon\Carbon::parse($row->starts_at, 'UTC')->setTimezone($tz)->format('d.m.Y H:i'),
                ];
            }

            $result['transferred'] = DB::table('event_registrations')
                ->where('user_id', $secondary->id)
                ->whereNotIn('occurrence_id', $primaryOccurrences)
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->count();

            DB::table('event_registrations')
                ->where('user_id', $secondary->id)
                ->whereNotIn('occurrence_id', $primaryOccurrences)
                ->update(['user_id' => $primary->id]);

            // Конфликтные записи (на дату записаны оба аккаунта): наличный долг secondary не теряем.
            // Если у primary на эту дату уже есть свой платёж — долг secondary дублирует его, гасим дубль;
            // иначе привязываем платёж к записи primary (он перейдёт на primary в шаге 5).
            $conflictRegs = DB::table('event_registrations')
                ->where('user_id', $secondary->id)
                ->whereIn('occurrence_id', $primaryOccurrences)
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->get(['id', 'occurrence_id']);
            foreach ($conflictRegs as $cr) {
                $primaryReg = DB::table('event_registrations')
                    ->where('user_id', $primary->id)->where('occurrence_id', $cr->occurrence_id)
                    ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')->first(['id']);
                if (!$primaryReg) {
                    continue;
                }
                $secPays = DB::table('payments')->where('registration_id', $cr->id)->where('method', 'cash')->where('status', 'pending')->get(['id']);
                foreach ($secPays as $sp) {
                    $primaryHasPayment = DB::table('payments')
                        ->where('registration_id', $primaryReg->id)->whereIn('status', ['pending', 'paid'])->exists();
                    if ($primaryHasPayment) {
                        DB::table('payments')->where('id', $sp->id)->update(['status' => 'cancelled', 'refund_reason' => 'merge_duplicate']);
                    } else {
                        DB::table('payments')->where('id', $sp->id)->update(['registration_id' => $primaryReg->id]);
                    }
                }
            }

            // Отменяем оставшиеся конфликтные записи secondary
            DB::table('event_registrations')
                ->where('user_id', $secondary->id)
                ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
                ->update([
                    'is_cancelled' => true,
                    'cancelled_at' => now(),
                    'status'       => 'cancelled',
                    'updated_at'   => now(),
                ]);

            // 4. Лог регистраций
            DB::table('event_registration_logs')
                ->where('user_id', $secondary->id)
                ->update(['user_id' => $primary->id]);
            DB::table('event_registration_logs')
                ->where('actor_id', $secondary->id)
                ->update(['actor_id' => $primary->id]);

            // 5. Платежи
            DB::table('payments')
                ->where('user_id', $secondary->id)
                ->update(['user_id' => $primary->id]);

            // 5a. Ограничения (баны организатора за неоплату наличных и т.п.) — на primary;
            // если у primary уже есть такое же активное (scope + organizer) — дубль не переносим.
            $secRestrictions = DB::table('user_restrictions')->where('user_id', $secondary->id)->get();
            foreach ($secRestrictions as $r) {
                $active = $r->ends_at === null || $r->ends_at > now();
                $dup = $active && DB::table('user_restrictions')
                    ->where('user_id', $primary->id)->where('scope', $r->scope)
                    ->where('organizer_id', $r->organizer_id)
                    ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->exists();
                if (!$dup) {
                    DB::table('user_restrictions')->where('id', $r->id)->update(['user_id' => $primary->id]);
                }
            }

            // 6. Виртуальный кошелёк — мержим баланс
            $secondaryWallets = DB::table('virtual_wallets')
                ->where('user_id', $secondary->id)
                ->get();

            foreach ($secondaryWallets as $sw) {
                $primaryWallet = DB::table('virtual_wallets')
                    ->where('user_id', $primary->id)
                    ->where('organizer_id', $sw->organizer_id)
                    ->first();

                if ($primaryWallet) {
                    // Переносим транзакции на кошелёк основного
                    DB::table('wallet_transactions')
                        ->where('wallet_id', $sw->id)
                        ->update(['wallet_id' => $primaryWallet->id]);

                    // Суммируем баланс
                    DB::table('virtual_wallets')
                        ->where('id', $primaryWallet->id)
                        ->increment('balance_minor', $sw->balance_minor);

                    DB::table('virtual_wallets')->where('id', $sw->id)->delete();
                } else {
                    // Переназначаем кошелёк основному
                    DB::table('virtual_wallets')
                        ->where('id', $sw->id)
                        ->update(['user_id' => $primary->id]);
                }
            }

            // 7. Абонементы и купоны
            DB::table('subscriptions')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);
            DB::table('coupons')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            // 8. Премиум-подписка
            $hasPremium = DB::table('premium_subscriptions')
                ->where('user_id', $primary->id)
                ->where('expires_at', '>', now())
                ->exists();
            if (!$hasPremium) {
                DB::table('premium_subscriptions')
                    ->where('user_id', $secondary->id)
                    ->update(['user_id' => $primary->id]);
            }

            // 9. Каналы уведомлений — без дублей по platform+chat_id
            $existingChannels = DB::table('user_notification_channels')
                ->where('user_id', $primary->id)
                ->pluck('chat_id')
                ->toArray();

            DB::table('user_notification_channels')
                ->where('user_id', $secondary->id)
                ->whereNotIn('chat_id', $existingChannels)
                ->update(['user_id' => $primary->id]);

            DB::table('user_notification_channels')
                ->where('user_id', $secondary->id)
                ->delete();

            // 10. Уведомления
            DB::table('user_notifications')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            // 11. Лист ожидания — без дублей по occurrence
            $primaryWaitlist = DB::table('occurrence_waitlist')
                ->where('user_id', $primary->id)
                ->pluck('occurrence_id')
                ->toArray();

            DB::table('occurrence_waitlist')
                ->where('user_id', $secondary->id)
                ->whereNotIn('occurrence_id', $primaryWaitlist)
                ->update(['user_id' => $primary->id]);

            DB::table('occurrence_waitlist')->where('user_id', $secondary->id)->delete();

            // 12. Команды — без дублей по event_team_id
            $primaryTeams = DB::table('event_team_members')
                ->where('user_id', $primary->id)
                ->pluck('event_team_id')
                ->toArray();

            DB::table('event_team_members')
                ->where('user_id', $secondary->id)
                ->whereNotIn('event_team_id', $primaryTeams)
                ->update(['user_id' => $primary->id]);

            DB::table('event_team_members')->where('user_id', $secondary->id)->delete();

            DB::table('event_team_invites')
                ->where('invited_user_id', $secondary->id)
                ->update(['invited_user_id' => $primary->id]);

            DB::table('event_team_applications')
                ->where('submitted_by_user_id', $secondary->id)
                ->update(['submitted_by_user_id' => $primary->id]);

            // 12a. Сохранённые команды игрока (user_teams) — владелец и участники
            DB::table('user_teams')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            $primaryUserTeams = DB::table('user_team_members')
                ->where('user_id', $primary->id)
                ->pluck('user_team_id')
                ->toArray();

            DB::table('user_team_members')
                ->where('user_id', $secondary->id)
                ->whereNotIn('user_team_id', $primaryUserTeams)
                ->update(['user_id' => $primary->id]);

            DB::table('user_team_members')->where('user_id', $secondary->id)->delete();

            // 13. Дружба — без дублей
            $primaryFriends = DB::table('friendships')
                ->where('user_id', $primary->id)
                ->pluck('friend_id')
                ->toArray();

            DB::table('friendships')
                ->where('user_id', $secondary->id)
                ->whereNotIn('friend_id', $primaryFriends)
                ->update(['user_id' => $primary->id]);

            DB::table('friendships')->where('user_id', $secondary->id)->delete();

            // 13a. Face ID / Touch ID: устройства вторичного аккаунта продолжают входить в основной
            DB::table('biometric_devices')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            // 14. Статистика — таблицы с UNIQUE(user_id, ...): наивный UPDATE падает,
            // если у primary уже есть строка с тем же ключом (см. report/merge_users_bug_2026-08-15.md).
            // Для пересекающихся строк агрегатные поля складываются в строку primary, старая удаляется.
            // Рейтинговые поля (elo/mu/sigma и производные) НЕ трогаются — они path-dependent,
            // пересчитываются только глобальным TournamentEloService/TournamentOpenSkillService::rebuildAll()
            // отдельной батч-задачей, не синхронно внутри merge().

            // 14a. player_tournament_stats — unique(event_id, user_id, team_id)
            $this->mergeUserOwnedRows(
                PlayerTournamentStats::class,
                $primary->id,
                $secondary->id,
                ['event_id', 'team_id'],
                [
                    'matches_played', 'matches_won', 'sets_won', 'sets_lost',
                    'points_scored', 'points_conceded',
                    'total_serves', 'total_aces', 'total_serve_errors',
                    'total_attacks', 'total_kills', 'total_attack_errors',
                    'total_blocks', 'total_block_errors',
                    'total_digs', 'total_reception_errors',
                    'total_assists', 'mvp_count',
                ],
                fn (PlayerTournamentStats $row) => $row->recalcRates()
            );

            // 14b. match_player_stats — unique(match_id, set_number, user_id)
            $this->mergeUserOwnedRows(
                MatchPlayerStats::class,
                $primary->id,
                $secondary->id,
                ['match_id', 'set_number'],
                [
                    'serves_total', 'aces', 'serve_errors',
                    'attacks_total', 'kills', 'attack_errors',
                    'blocks', 'block_errors',
                    'digs', 'reception_errors',
                    'assists', 'points_scored',
                ]
            );

            // 14b-2. Поочковый ввод и состав. Ключ строк состава — (match, set, team, user): при конфликте
            // (оба игрока в одном составе) строка secondary удаляется, строка primary остаётся.
            $this->mergeUserOwnedRows(
                MatchSetLineup::class,
                $primary->id,
                $secondary->id,
                ['match_id', 'set_number', 'team_id'],
                []
            );
            foreach ([
                ['match_rally_events', ['player_id', 'dig_user_id', 'assist_user_id', 'recorded_by_user_id']],
                ['match_lineup_events', ['out_user_id', 'in_user_id', 'recorded_by_user_id']],
                ['match_set_starts', ['recorded_by_user_id']],
                ['match_set_lineups', ['recorded_by_user_id']],
                ['match_action_log', ['recorded_by_user_id']],
            ] as [$table, $columns]) {
                foreach ($columns as $column) {
                    DB::table($table)->where($column, $secondary->id)->update([$column => $primary->id]);
                }
            }

            // 14c. tournament_season_stats — unique(season_id, league_id, user_id)
            $this->mergeUserOwnedRows(
                TournamentSeasonStats::class,
                $primary->id,
                $secondary->id,
                ['season_id', 'league_id'],
                [
                    'rounds_played', 'matches_played', 'matches_won',
                    'sets_won', 'sets_lost', 'points_scored', 'points_conceded',
                ],
                function (TournamentSeasonStats $row) {
                    $row->match_win_rate = $row->matches_played > 0
                        ? round(($row->matches_won / $row->matches_played) * 100, 2) : 0;
                    $totalSets = $row->sets_won + $row->sets_lost;
                    $row->set_win_rate = $totalSets > 0
                        ? round(($row->sets_won / $totalSets) * 100, 2) : 0;
                    // best_placement — «лучший», не сумма; current_streak/elo_season/mu_season/
                    // sigma_season — не суммируются, оставляем значения строки primary как есть.
                }
            );

            // 14d. player_pair_stats / player_opponent_stats — user_id встречается в ДВУХ ролях
            // (сам игрок и партнёр/соперник) + строки, где secondary и primary были парой/соперниками
            // ДРУГ С ДРУГОМ, после слияния бессмысленны («сам себе пара») — удаляются.
            $this->mergePairStats($primary->id, $secondary->id);
            $this->mergeOpponentStats($primary->id, $secondary->id);

            // 14e. career_stats пересчитывается НАЧИСТО из уже объединённых player_tournament_stats —
            // проще и надёжнее, чем построчно суммировать (см. TournamentStatsService::rebuildCareerStats).
            PlayerCareerStats::where('user_id', $secondary->id)->delete();
            (new TournamentStatsService())->rebuildCareerStats($primary->id);

            // 15. Device tokens
            DB::table('device_tokens')->where('user_id', $secondary->id)->update(['user_id' => $primary->id]);

            // 16. Пляжные зоны — без дублей по zone
            $primaryZones = DB::table('user_beach_zones')
                ->where('user_id', $primary->id)
                ->pluck('zone')
                ->toArray();
            DB::table('user_beach_zones')
                ->where('user_id', $secondary->id)
                ->whereNotIn('zone', $primaryZones)
                ->update(['user_id' => $primary->id]);
            DB::table('user_beach_zones')->where('user_id', $secondary->id)->delete();

            // 17. Классические позиции — без дублей по position
            $primaryPositions = DB::table('user_classic_positions')
                ->where('user_id', $primary->id)
                ->pluck('position')
                ->toArray();
            DB::table('user_classic_positions')
                ->where('user_id', $secondary->id)
                ->whereNotIn('position', $primaryPositions)
                ->update(['user_id' => $primary->id]);
            DB::table('user_classic_positions')->where('user_id', $secondary->id)->delete();

            // Геопозиция secondary не переносится — удаляется (согласие было дано на другой аккаунт)
            DB::table('user_geo')->where('user_id', $secondary->id)->delete();

            // 18. Помечаем вторичный аккаунт
            $secondary->merged_into_user_id = $primary->id;
            $secondary->save();

            // Цепочки: те, кто раньше был слит в secondary, теперь указывают на primary (A→B, затем B→C ⇒ A→C)
            DB::table('users')->where('merged_into_user_id', $secondary->id)->where('id', '!=', $secondary->id)
                ->update(['merged_into_user_id' => $primary->id]);

            DB::table('users')->where('id', $secondary->id)->update(['deleted_at' => now()]);

            // Единственный постоянный (не зависящий от LOG_LEVEL) след слияния — до
            // 2026-09-25 merge() не оставлял в БД ничего, кроме Log::info (который на
            // этом сервере вообще никогда не пишется, LOG_LEVEL=warning, см.
            // report/kernel_cleanup_recon.md).
            AdminAuditLogger::log(
                action: 'user.merge',
                targetType: 'user',
                targetId: $primary->id,
                meta: [
                    'secondary_user_id'          => $secondary->id,
                    'transferred_to_primary'     => $transferredToPrimary,
                    'moved_to_account_links'      => $movedToAccountLinks,
                    'registrations_transferred'  => $result['transferred'],
                    'cancelled_conflicts'        => count($result['cancelled_conflicts']),
                ],
            );

            Log::info("UserMerge: #{$secondary->id} → #{$primary->id}", [
                'transferred'         => $result['transferred'],
                'cancelled_conflicts' => count($result['cancelled_conflicts']),
            ]);
        });

        // Этап 5: рейтинг primary — по объединённой истории игр (полный пересчёт в очереди, после коммита).
        try {
            \App\Jobs\RecalculateTournamentRatingsJob::dispatch(null)->afterCommit();
        } catch (\Throwable $e) {
            \Log::warning('Merge: ratings recalculation dispatch failed: ' . $e->getMessage());
        }

        return $result;
    }

    public function findDuplicates(): array
    {
        $result  = [];
        $seenIds = [];

        // 1. По совпадению телефона
        $phoneGroups = DB::select("
            SELECT phone, array_agg(id ORDER BY id) as user_ids
            FROM users
            WHERE phone IS NOT NULL AND phone != ''
              AND is_bot = false
              AND deleted_at IS NULL
              AND merged_into_user_id IS NULL
            GROUP BY phone
            HAVING COUNT(*) > 1
            ORDER BY COUNT(*) DESC, phone
        ");

        foreach ($phoneGroups as $g) {
            $ids   = array_map('intval', explode(',', trim($g->user_ids, '{}')));
            $users = User::whereIn('id', $ids)->orderBy('id')->get();

            foreach ($ids as $id) {
                $seenIds[$id] = true;
            }

            [$statsMap, $recommendedPrimaryId] = $this->buildGroupStats($users);

            $lastNames = $users->pluck('last_name')->filter()->unique();
            $level     = ($lastNames->count() === 1) ? 'red' : 'yellow';
            $label     = ($level === 'red') ? 'Фамилия + телефон' : 'Только телефон';

            $conflictsMap = [];
            foreach ($users as $u) {
                if ($u->id !== $recommendedPrimaryId) {
                    $conflictsMap[$u->id] = $this->upcomingConflicts($recommendedPrimaryId, $u->id);
                }
            }

            $result[] = [
                'level'               => $level,
                'label'               => $label,
                'phone'               => $g->phone,
                'users'               => $users,
                'stats'               => $statsMap,
                'recommended_primary' => $recommendedPrimaryId,
                'conflicts'           => $conflictsMap,
            ];
        }

        // 2. По совпадению имя + фамилия (исключая уже найденных по телефону)
        $excludeIds   = empty($seenIds) ? [0] : array_keys($seenIds);
        $placeholders = implode(',', $excludeIds);

        // Вычисляемое имя: first+last если заполнены, иначе поле name (как в User::getNameAttribute)
        $nameGroups = DB::select("
            SELECT name_key,
                   array_agg(id ORDER BY id) AS user_ids
            FROM (
                SELECT id,
                    LOWER(TRIM(
                        CASE
                            WHEN TRIM(COALESCE(first_name,'')) != '' OR TRIM(COALESCE(last_name,'')) != ''
                            THEN COALESCE(first_name,'') || ' ' || COALESCE(last_name,'')
                            ELSE COALESCE(name,'')
                        END
                    )) AS name_key
                FROM users
                WHERE is_bot = false
                  AND deleted_at IS NULL
                  AND merged_into_user_id IS NULL
                  AND id NOT IN ({$placeholders})
            ) sub
            WHERE name_key != '' AND name_key != 'пользователь'
            GROUP BY name_key
            HAVING COUNT(*) > 1
            ORDER BY COUNT(*) DESC, name_key
        ");

        foreach ($nameGroups as $g) {
            $ids   = array_map('intval', explode(',', trim($g->user_ids, '{}')));
            $users = User::whereIn('id', $ids)->orderBy('id')->get();

            foreach ($ids as $id) {
                $seenIds[$id] = true;
            }

            [$statsMap, $recommendedPrimaryId] = $this->buildGroupStats($users);

            $conflictsMap = [];
            foreach ($users as $u) {
                if ($u->id !== $recommendedPrimaryId) {
                    $conflictsMap[$u->id] = $this->upcomingConflicts($recommendedPrimaryId, $u->id);
                }
            }

            $result[] = [
                'level'               => 'yellow',
                'label'               => 'Имя + Фамилия',
                'phone'               => null,
                'users'               => $users,
                'stats'               => $statsMap,
                'recommended_primary' => $recommendedPrimaryId,
                'conflicts'           => $conflictsMap,
            ];
        }

        // 3. Перепутаны местами имя и фамилия (first_name одного = last_name другого и наоборот)
        $excludeIds3  = empty($seenIds) ? [0] : array_keys($seenIds);
        $placeholders3 = implode(',', $excludeIds3);

        $swappedPairs = DB::select("
            SELECT LEAST(a.id, b.id) AS id1, GREATEST(a.id, b.id) AS id2
            FROM users a
            JOIN users b
                ON  LOWER(TRIM(a.first_name)) = LOWER(TRIM(b.last_name))
                AND LOWER(TRIM(a.last_name))  = LOWER(TRIM(b.first_name))
                AND a.id < b.id
                AND TRIM(COALESCE(a.first_name,'')) != ''
                AND TRIM(COALESCE(a.last_name,''))  != ''
                AND TRIM(COALESCE(b.first_name,'')) != ''
                AND TRIM(COALESCE(b.last_name,''))  != ''
            WHERE a.is_bot = false AND a.deleted_at IS NULL AND a.merged_into_user_id IS NULL
              AND b.is_bot = false AND b.deleted_at IS NULL AND b.merged_into_user_id IS NULL
              AND a.id NOT IN ({$placeholders3})
              AND b.id NOT IN ({$placeholders3})
        ");

        // Объединяем пары в группы (один человек может совпасть с несколькими)
        $swapGroups = [];
        foreach ($swappedPairs as $pair) {
            $id1 = (int) $pair->id1;
            $id2 = (int) $pair->id2;
            $placed = false;
            foreach ($swapGroups as &$grp) {
                if (in_array($id1, $grp, true) || in_array($id2, $grp, true)) {
                    $grp = array_unique(array_merge($grp, [$id1, $id2]));
                    $placed = true;
                    break;
                }
            }
            unset($grp);
            if (!$placed) {
                $swapGroups[] = [$id1, $id2];
            }
        }

        foreach ($swapGroups as $ids) {
            // Пропускаем если кто-то из пары уже попал в seenIds
            if (array_intersect($ids, array_keys($seenIds))) continue;

            $users = User::whereIn('id', $ids)->orderBy('id')->get();

            foreach ($ids as $id) {
                $seenIds[$id] = true;
            }

            [$statsMap, $recommendedPrimaryId] = $this->buildGroupStats($users);

            $conflictsMap = [];
            foreach ($users as $u) {
                if ($u->id !== $recommendedPrimaryId) {
                    $conflictsMap[$u->id] = $this->upcomingConflicts($recommendedPrimaryId, $u->id);
                }
            }

            $result[] = [
                'level'               => 'yellow',
                'label'               => 'Имя ↔ Фамилия переставлены',
                'phone'               => null,
                'users'               => $users,
                'stats'               => $statsMap,
                'recommended_primary' => $recommendedPrimaryId,
                'conflicts'           => $conflictsMap,
            ];
        }

        // 4. То же ФИО в другом алфавите или порядке слов («Иван Петров» / «Ivan Petrov»): иностранцы пишут латиницей,
        //    а у части старых пользователей латиница уже переведена в кириллицу. Ключ нестрогий — только подсказка админу.
        $rows = DB::table('users')
            ->select(['id', 'first_name', 'last_name'])
            ->where('is_bot', false)
            ->whereNull('deleted_at')
            ->whereNull('merged_into_user_id')
            ->whereRaw("TRIM(COALESCE(first_name,'')) != '' AND TRIM(COALESCE(last_name,'')) != ''")
            ->when(!empty($seenIds), fn ($q) => $q->whereNotIn('id', array_keys($seenIds)))
            ->get();

        $byKey = [];
        foreach ($rows as $r) {
            $key = \App\Support\CountryRules::looseNameKey($r->first_name, $r->last_name);
            if ($key !== '' && str_contains($key, ' ')) {
                $byKey[$key][] = (int) $r->id;
            }
        }

        foreach ($byKey as $ids) {
            if (count($ids) < 2) continue;

            $users = User::whereIn('id', $ids)->orderBy('id')->get();
            foreach ($ids as $id) {
                $seenIds[$id] = true;
            }

            [$statsMap, $recommendedPrimaryId] = $this->buildGroupStats($users);

            $conflictsMap = [];
            foreach ($users as $u) {
                if ($u->id !== $recommendedPrimaryId) {
                    $conflictsMap[$u->id] = $this->upcomingConflicts($recommendedPrimaryId, $u->id);
                }
            }

            $result[] = [
                'level'               => 'yellow',
                'label'               => 'Имя + Фамилия (латиница/кириллица)',
                'phone'               => null,
                'users'               => $users,
                'stats'               => $statsMap,
                'recommended_primary' => $recommendedPrimaryId,
                'conflicts'           => $conflictsMap,
            ];
        }

        return $result;
    }

    private function buildGroupStats($users): array
    {
        $statsMap = [];
        $scores   = [];
        foreach ($users as $u) {
            $stats            = $this->userStats($u->id);
            $statsMap[$u->id] = $stats;
            $scores[$u->id]   = $stats['registrations'] * 2
                              + $stats['payments'] * 3
                              + ($stats['profile_complete'] ? 5 : 0);
        }
        // Пустышка — всегда secondary: реальный аккаунт остаётся главным
        foreach ($users as $u) {
            if ($u->is_placeholder) {
                $scores[$u->id] -= 1000000;
            }
        }
        arsort($scores);
        return [$statsMap, array_key_first($scores)];
    }

    public function statsFor(int $userId): array
    {
        return $this->userStats($userId);
    }

    private function userStats(int $userId): array
    {
        $registrations = DB::table('event_registrations')
            ->where('user_id', $userId)
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
            ->count();

        $cancelledRegistrations = DB::table('event_registrations')
            ->where('user_id', $userId)
            ->whereRaw('(is_cancelled = true OR status = \'cancelled\')')
            ->count();

        $upcomingRows = DB::table('event_registrations as er')
            ->join('event_occurrences as eo', 'eo.id', '=', 'er.occurrence_id')
            ->join('events as e', 'e.id', '=', 'er.event_id')
            ->where('er.user_id', $userId)
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
            ->where('eo.starts_at', '>', now('UTC'))
            ->orderBy('eo.starts_at')
            ->select('e.id as event_id', 'eo.id as occurrence_id', 'e.title', 'eo.starts_at', 'er.position')
            ->get();

        $lastRegAt = DB::table('event_registrations')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->value('created_at');

        $payments = DB::table('payments')
            ->where('user_id', $userId)
            ->count();

        $cancelledPayments = DB::table('payments')
            ->where('user_id', $userId)
            ->where('status', 'cancelled')
            ->count();

        $walletBalance = DB::table('virtual_wallets')
            ->where('user_id', $userId)
            ->sum('balance_minor');

        $user = User::find($userId);
        $profileComplete = !is_null($user?->profile_completed_at);

        // Активные ограничения (баны): при слиянии переезжают на основной аккаунт
        $bans = DB::table('user_restrictions as r')
            ->leftJoin('users as o', 'o.id', '=', 'r.organizer_id')
            ->where('r.user_id', $userId)
            ->where(fn ($q) => $q->whereNull('r.ends_at')->orWhere('r.ends_at', '>', now()))
            ->orderBy('r.id')
            ->get(['r.id', 'r.scope', 'r.organizer_id', 'r.ends_at', 'r.reason', 'r.created_at', 'o.first_name as org_first', 'o.last_name as org_last'])
            ->map(function ($r) {
                $r->organizer_name = trim(($r->org_last ?? '') . ' ' . ($r->org_first ?? ''));
                return $r;
            });

        return [
            'registrations'          => $registrations,
            'cancelled_registrations' => $cancelledRegistrations,
            'upcoming'               => $upcomingRows->count(),
            'upcoming_rows'          => $upcomingRows,
            'last_reg_at'            => $lastRegAt,
            'payments'               => $payments,
            'cancelled_payments'     => $cancelledPayments,
            'wallet_balance'         => (int) $walletBalance,
            'profile_complete'       => $profileComplete,
            'bans'                   => $bans,
        ];
    }

    /** Возвращает кол-во конфликтующих будущих записей между двумя пользователями */
    public function upcomingConflicts(int $primaryId, int $secondaryId): int
    {
        $primaryOccurrences = DB::table('event_registrations')
            ->where('user_id', $primaryId)
            ->whereRaw('(is_cancelled IS NULL OR is_cancelled = false)')
            ->pluck('occurrence_id')
            ->toArray();

        if (empty($primaryOccurrences)) {
            return 0;
        }

        return DB::table('event_registrations as er')
            ->join('event_occurrences as eo', 'eo.id', '=', 'er.occurrence_id')
            ->where('er.user_id', $secondaryId)
            ->whereIn('er.occurrence_id', $primaryOccurrences)
            ->whereRaw('(er.is_cancelled IS NULL OR er.is_cancelled = false)')
            ->where('eo.starts_at', '>', now('UTC'))
            ->count();
    }

    /**
     * Сохраняет provider id secondary-аккаунта как псевдоним на primary, когда primary уже
     * владеет своим значением этого поля (иначе id secondary просто обнулился бы без следа —
     * баг, найденный и закрытый 2026-09-25, см. report/account_links_audit_2026-09-25.md).
     * (provider, provider_user_id) уникальна — если строка уже существует (например, после
     * более раннего merge той же пары), перепривязываем её к актуальному primary, а не дублируем.
     */
    private function upsertAccountLink(string $provider, string $providerUserId, int $primaryId, int $secondaryId): void
    {
        $existing = DB::table('account_links')
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($existing) {
            DB::table('account_links')->where('id', $existing->id)->update([
                'user_id'              => $primaryId,
                'source'               => 'merge',
                'merged_from_user_id'  => $secondaryId,
                'updated_at'           => now(),
            ]);

            return;
        }

        DB::table('account_links')->insert([
            'user_id'             => $primaryId,
            'provider'             => $provider,
            'provider_user_id'     => $providerUserId,
            'source'               => 'merge',
            'merged_from_user_id'  => $secondaryId,
            'created_at'           => now(),
            'updated_at'           => now(),
        ]);
    }

    /**
     * Переносит строки secondary→primary для моделей вида "статистика по user_id + доп. ключ"
     * (player_tournament_stats, match_player_stats, tournament_season_stats). Без конфликта —
     * простой перенос user_id. При конфликте (у primary уже есть строка с тем же доп. ключом) —
     * суммирует числовые агрегатные поля в строку primary и удаляет строку secondary.
     *
     * @param class-string<\Illuminate\Database\Eloquent\Model> $modelClass
     * @param string[] $extraKeyFields доп. поля ключа (без user_id), определяющие UNIQUE-констрейнт
     * @param string[] $sumFields числовые поля, которые складываются при конфликте
     * @param (callable(\Illuminate\Database\Eloquent\Model):void)|null $afterSum пересчёт производных полей (rates)
     */
    private function mergeUserOwnedRows(
        string $modelClass,
        int $primaryId,
        int $secondaryId,
        array $extraKeyFields,
        array $sumFields,
        ?callable $afterSum = null
    ): void {
        $keyOf = fn ($row) => implode('|', array_map(fn ($f) => $row->$f, $extraKeyFields));

        $primaryKeys = $modelClass::where('user_id', $primaryId)->get($extraKeyFields)
            ->map($keyOf)->flip();

        foreach ($modelClass::where('user_id', $secondaryId)->get() as $row) {
            $key = $keyOf($row);

            if (!$primaryKeys->has($key)) {
                $row->user_id = $primaryId;
                $row->save();
                $primaryKeys->put($key, true);
                continue;
            }

            $query = $modelClass::where('user_id', $primaryId);
            foreach ($extraKeyFields as $f) {
                $query->where($f, $row->$f);
            }
            $target = $query->first();

            foreach ($sumFields as $f) {
                $target->$f = ($target->$f ?? 0) + ($row->$f ?? 0);
            }
            if ($afterSum) {
                $afterSum($target);
            }
            $target->save();
            $row->delete();
        }
    }

    /**
     * player_pair_stats: user_id встречается в player1_id ИЛИ player2_id, инвариант
     * player1_id < player2_id (не FK, соглашение приложения). Строка, где secondary и primary были
     * парой ДРУГ С ДРУГОМ — удаляется («сам себе пара» после слияния бессмысленна).
     */
    private function mergePairStats(int $primaryId, int $secondaryId): void
    {
        $rows = PlayerPairStats::where('player1_id', $secondaryId)
            ->orWhere('player2_id', $secondaryId)
            ->get();

        foreach ($rows as $row) {
            $partnerId = $row->player1_id === $secondaryId ? $row->player2_id : $row->player1_id;

            if ($partnerId === $primaryId) {
                $row->delete();
                continue;
            }

            $newPlayer1 = min($partnerId, $primaryId);
            $newPlayer2 = max($partnerId, $primaryId);

            $target = PlayerPairStats::where('player1_id', $newPlayer1)
                ->where('player2_id', $newPlayer2)
                ->first();

            if ($target && $target->id !== $row->id) {
                $target->matches_together += $row->matches_together;
                $target->wins_together += $row->wins_together;
                $target->save();
                $row->delete();
            } else {
                $row->player1_id = $newPlayer1;
                $row->player2_id = $newPlayer2;
                $row->save();
            }
        }
    }

    /**
     * player_opponent_stats: user_id встречается в user_id ИЛИ opponent_id (несимметричные строки —
     * "user против opponent" и "opponent против user" хранятся отдельно). Строка secondary↔primary
     * (в любом направлении) удаляется — после слияния "сам против себя" не имеет смысла.
     */
    private function mergeOpponentStats(int $primaryId, int $secondaryId): void
    {
        // secondary как «игрок» (user_id = secondary)
        foreach (PlayerOpponentStats::where('user_id', $secondaryId)->get() as $row) {
            if ($row->opponent_id === $primaryId) {
                $row->delete();
                continue;
            }

            $target = PlayerOpponentStats::where('user_id', $primaryId)
                ->where('opponent_id', $row->opponent_id)
                ->first();

            if ($target) {
                $target->matches_against += $row->matches_against;
                $target->wins_against += $row->wins_against;
                $target->save();
                $row->delete();
            } else {
                $row->user_id = $primaryId;
                $row->save();
            }
        }

        // secondary как «соперник» (opponent_id = secondary) у ДРУГИХ игроков
        foreach (PlayerOpponentStats::where('opponent_id', $secondaryId)->get() as $row) {
            if ($row->user_id === $primaryId) {
                $row->delete();
                continue;
            }

            $target = PlayerOpponentStats::where('user_id', $row->user_id)
                ->where('opponent_id', $primaryId)
                ->first();

            if ($target) {
                $target->matches_against += $row->matches_against;
                $target->wins_against += $row->wins_against;
                $target->save();
                $row->delete();
            } else {
                $row->opponent_id = $primaryId;
                $row->save();
            }
        }
    }

    /** Голоса за уровень: перенос secondary → primary без нарушения unique(voter_id, target_id, direction). */
    private function mergeLevelVotes(int $primaryId, int $secondaryId): void
    {
        // голоса друг за друга после слияния — «сам за себя»
        DB::table('user_level_votes')->where(fn ($q) => $q->where('voter_id', $primaryId)->where('target_id', $secondaryId))
            ->orWhere(fn ($q) => $q->where('voter_id', $secondaryId)->where('target_id', $primaryId))->delete();
        // secondary как голосующий: при конфликте (у primary уже есть голос за ту же цель и направление) — выбрасываем голос secondary
        DB::statement('DELETE FROM user_level_votes s WHERE s.voter_id = ? AND EXISTS (SELECT 1 FROM user_level_votes p WHERE p.voter_id = ? AND p.target_id = s.target_id AND p.direction = s.direction)', [$secondaryId, $primaryId]);
        DB::table('user_level_votes')->where('voter_id', $secondaryId)->update(['voter_id' => $primaryId]);
        // secondary как цель
        DB::statement('DELETE FROM user_level_votes s WHERE s.target_id = ? AND EXISTS (SELECT 1 FROM user_level_votes p WHERE p.target_id = ? AND p.voter_id = s.voter_id AND p.direction = s.direction)', [$secondaryId, $primaryId]);
        DB::table('user_level_votes')->where('target_id', $secondaryId)->update(['target_id' => $primaryId]);
        // на всякий случай: голос за самого себя
        DB::table('user_level_votes')->whereColumn('voter_id', 'target_id')->where('voter_id', $primaryId)->delete();
    }
}
