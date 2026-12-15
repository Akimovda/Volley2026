<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\User;
use App\Support\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminUserController extends Controller
{
    public function index(Request $request)
    {
        // -----------------------------
        // Filters
        // -----------------------------
        $q = trim((string) $request->get('q', ''));
        $role = $request->get('role'); // admin|organizer|staff|user|banned|null

        // 'banned' — виртуальный псевдо-роль-фильтр из ссылки "Бан-лист" на дашборде.
        // Реального users.role='banned' не существует — блокировка живёт в user_restrictions.
        $isBannedView = ($role === 'banned');

        // Только events-блокировки:
        // all | restricted | not_restricted
        $restricted = (string) $request->get('restricted', 'all');

        // Опции для select в blade (раньше отсутствовали => ошибка)
        $restrictedOptions = [
            'all'            => __('admin.restricted_all'),
            'restricted'     => __('admin.restricted_restricted'),
            'not_restricted' => __('admin.restricted_not_restricted'),
        ];

        // -----------------------------
        // Base query
        // -----------------------------
        $query = User::query();

        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->whereRaw(\App\Support\NameSearch::ilike('name'), [\App\Support\NameSearch::text("%{$q}%")])
                    ->orWhereRaw(\App\Support\NameSearch::ilike('first_name'), [\App\Support\NameSearch::text("%{$q}%")])
                    ->orWhereRaw(\App\Support\NameSearch::ilike('last_name'), [\App\Support\NameSearch::text("%{$q}%")])
                    ->orWhereRaw(\App\Support\NameSearch::ilike("CONCAT(last_name, ' ', first_name)"), [\App\Support\NameSearch::text("%{$q}%")])
                    ->orWhereRaw(\App\Support\NameSearch::ilike("CONCAT(first_name, ' ', last_name)"), [\App\Support\NameSearch::text("%{$q}%")])
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('telegram_username', 'like', "%{$q}%")
                    ->orWhere('telegram_id', 'like', "%{$q}%")
                    ->orWhere('vk_id', 'like', "%{$q}%")
                    ->orWhere('vk_email', 'like', "%{$q}%")
                    ->orWhere('yandex_id', 'like', "%{$q}%")
                    ->orWhere('max_user_id', 'like', "%{$q}%")
                    ->orWhere('yandex_email', 'like', "%{$q}%");
            });
        }

        $now = now();

        if ($isBannedView) {
            // Бан-лист: показываем пользователей с активным ограничением (scope=events),
            // независимо от их реальной users.role.
            $bannedUserIdsSubquery = DB::table('user_restrictions')
                ->select('user_id')
                ->where('scope', 'events')
                ->where(function ($w) use ($now) {
                    $w->whereNull('ends_at')
                      ->orWhere('ends_at', '>', $now);
                });

            $query->whereIn('id', $bannedUserIdsSubquery);
        } else {
            if (!empty($role)) {
                $query->where('role', $role);
            }

            // -----------------------------
            // Restriction filter (active events restrictions)
            // active = ends_at is null OR ends_at > now()
            // scope = 'events'
            // -----------------------------
            if ($restricted === 'restricted' || $restricted === 'not_restricted') {
                $restrictedUserIdsSubquery = DB::table('user_restrictions')
                    ->select('user_id')
                    ->where('scope', 'events')
                    ->where(function ($w) use ($now) {
                        $w->whereNull('ends_at')
                          ->orWhere('ends_at', '>', $now);
                    });

                if ($restricted === 'restricted') {
                    $query->whereIn('id', $restrictedUserIdsSubquery);
                } else { // not_restricted
                    $query->whereNotIn('id', $restrictedUserIdsSubquery);
                }
            }
        }

        $users = $query->orderByDesc('id')->paginate(25)->withQueryString();
        $roles = ['user', 'admin', 'organizer', 'staff'];
        $dupCount = count(app(\App\Services\UserMergeService::class)->findDuplicates());

        // Для бан-листа подтягиваем саму запись ограничения (дата блокировки, event_ids)
        // по одной активной записи scope=events на пользователя.
        $restrictionsByUser = collect();
        if ($isBannedView && $users->count() > 0) {
            $restrictionsByUser = DB::table('user_restrictions')
                ->where('scope', 'events')
                ->whereIn('user_id', $users->pluck('id'))
                ->where(function ($w) use ($now) {
                    $w->whereNull('ends_at')
                      ->orWhere('ends_at', '>', $now);
                })
                ->orderByDesc('id')
                ->get()
                ->unique('user_id')
                ->keyBy('user_id');
        }

        return view('admin.users.index', compact(
            'users',
            'roles',
            'q',
            'role',
            'restricted',
            'restrictedOptions',
            'dupCount',
            'isBannedView',
            'restrictionsByUser'
        ));
    }

    public function show($user)
    {
        // Открываем и soft-deleted пользователей, чтобы админ мог видеть историю
        $user = User::withTrashed()->findOrFail($user);

        $linkAudits = [];
        if (DB::getSchemaBuilder()->hasTable('account_link_audits')) {
            $linkAudits = DB::table('account_link_audits')
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        $adminAudits = [];
        if (DB::getSchemaBuilder()->hasTable('admin_audits')) {
            $adminAudits = DB::table('admin_audits')
                ->where('target_type', 'user')
                ->where('target_id', $user->id)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        // Active restrictions for right-block (если используете в show.blade.php)
        $restrictions = [];
        if (DB::getSchemaBuilder()->hasTable('user_restrictions')) {
            $now = now();
            $restrictions = DB::table('user_restrictions')
                ->where('user_id', $user->id)
                ->whereIn('scope', ['events', 'organizer'])
                ->where(function ($q) use ($now) {
                    $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->orderByDesc('id')
                ->get();

            $restrictionOrganizerIds = $restrictions->pluck('organizer_id')->filter()->unique()->values();
            if ($restrictionOrganizerIds->isNotEmpty()) {
                $organizerNames = \App\Models\User::whereIn('id', $restrictionOrganizerIds)
                    ->get(['id', 'first_name', 'last_name'])
                    ->keyBy('id');
                $restrictions = $restrictions->map(function ($r) use ($organizerNames) {
                    $r->organizer_name = $r->organizer_id && $organizerNames->has($r->organizer_id)
                        ? trim($organizerNames[$r->organizer_id]->first_name . ' ' . $organizerNames[$r->organizer_id]->last_name)
                        : null;
                    return $r;
                });
            }
        }

        $roles = ['user', 'admin', 'organizer', 'staff'];
        $brands = Brand::cached()->where('is_default', false);

        return view('admin.users.show', compact('user', 'roles', 'brands', 'linkAudits', 'adminAudits', 'restrictions'));
    }

    /**
     * Полное удаление пользователя (purge).
     * Требуем confirm=yes
     */
    public function purge(Request $request, $user)
    {
        // Поддержка purge для soft-deleted (анонимизированных) пользователей
        $user = User::withTrashed()->findOrFail($user);

        if ((int) auth()->id() === (int) $user->id) {
            return back()->withErrors(['user' => 'Нельзя удалить самого себя.']);
        }

        $data = $request->validate([
            'confirm' => ['required', 'in:yes'],
            'note'    => ['nullable', 'string', 'max:500'],
        ], [
            'confirm.in' => 'Подтверждение удаления не пройдено.',
        ]);

        $userId = (int) $user->id;
        $email  = (string) ($user->email ?? '');

        // Активный бан/долг: до жёсткого удаления сохраняем только хеши идентификаторов входа
        \App\Services\DebtorIdentityGuard::captureOnDelete($user);

        // === ШАГ 1: Всё вне транзакции — FK чистка ===
        $uid = $user->id;

        // Удаляем медиа через Spatie (до удаления юзера)
        try {
            $user->clearMediaCollection();
        } catch (\Throwable $e) {}

        // Удаляем файл профиля
        $path = $user->profile_photo_path ?? null;
        if (!empty($path)) {
            try {
                Storage::disk(config('jetstream.profile_photo_disk', 'public'))->delete($path);
            } catch (\Throwable $e) {}
        }

        // Полное удаление связанных записей
        $deleteByUserId = [
            'account_delete_requests', 'broadcast_recipients',
            'channel_bind_requests', 'event_registrations',
            'event_team_applications', 'event_team_member_audits',
            'event_team_members', 'max_bindings', 'occurrence_waitlist',
            'organizer_requests', 'payment_settings',
            'user_beach_zones', 'user_classic_positions',
            'user_notification_channels', 'user_notifications',
            'user_restrictions', 'virtual_wallets',
            'event_private_accesses',
        ];
        foreach ($deleteByUserId as $table) {
            try { \DB::table($table)->where('user_id', $uid)->delete(); } catch (\Throwable $e) {}
        }

        // Удаляем с разными колонками
        foreach ([
            ['account_link_audits',  ['user_id', 'linked_from_user_id']],
            ['account_link_codes',   ['user_id', 'consumed_by_user_id']],
            ['account_links',        ['user_id']],
            ['event_team_invites',   ['invited_by_user_id', 'invited_user_id']],
            ['friendships',          ['user_id', 'friend_id']],
            ['organizer_requests',   ['user_id']],
            ['payments',             ['user_id']],
            ['premium_subscriptions',['user_id']],
            ['profile_visits',       ['profile_user_id', 'visitor_user_id']],
            ['subscriptions',        ['user_id']],
            ['user_level_votes',     ['target_id', 'voter_id']],
            ['user_play_likes',      ['liker_id', 'target_id']],
        ] as [$table, $cols]) {
            foreach ($cols as $col) {
                try { \DB::table($table)->where($col, $uid)->delete(); } catch (\Throwable $e) {}
            }
        }

        // Обнуляем (не удаляем)
        foreach ([
            ['admin_audits',          'actor_user_id'],
            ['broadcasts',            'created_by'],
            ['coupon_templates',      'organizer_id'],
            ['coupons',               'organizer_id'],
            ['event_templates',       'organizer_id'],
            ['event_templates',       'owner_user_id'],
            ['event_templates',       'user_id'],
            ['events',                'organizer_id'],
            ['events',                'trainer_user_id'],
            ['locations',             'organizer_id'],
            ['organizer_requests',    'reviewed_by'],
            ['organizer_staff',       'organizer_id'],
            ['organizer_staff',       'staff_user_id'],
            ['payments',              'organizer_id'],
            ['staff_logs',            'organizer_id'],
            ['staff_logs',            'staff_user_id'],
            ['subscription_templates','organizer_id'],
            ['volleyball_schools',    'organizer_id'],
        ] as [$table, $col]) {
            try {
                if (\DB::getSchemaBuilder()->hasColumn($table, $col)) {
                    \DB::table($table)->where($col, $uid)->update([$col => null]);
                }
            } catch (\Throwable $e) {}
        }

        // === ШАГ 2: Минимальная транзакция — только удаление юзера ===
        DB::transaction(function () use ($request, $user, $userId, $email, $data) {

            // 2) Удаляем пользователя
            if (method_exists($user, 'forceDelete')) {
                $user->forceDelete();
            } else {
                $user->delete();
            }

            // 3) Аудит
            AdminAuditLogger::log(
                action: 'user.delete.purge',
                targetType: 'user',
                targetId: (string) $userId,
                meta: [
                    'email'   => $email,
                    'confirm' => 'yes',
                ],
                note: !empty($data['note']) ? (string) $data['note'] : 'Purge from admin',
                request: $request,
            );
        });

        return redirect()->route('admin.users.index')
            ->with('status', "Пользователь #{$userId} удалён полностью (purge).");
    }
}
