<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UserNotificationService;
use App\Support\AdminAuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Самоназначение организатором: окно «Хотите стать организатором?» вместо заявки.
 * Взрослый игрок с галочкой «согласен с правилами» получает роль сразу; младше 18 — только вручную через поддержку.
 */
class OrganizerBecomeController extends Controller
{
    private const ADULT_AGE = 18;

    public function show(Request $request)
    {
        $user = $request->user();

        if ($this->alreadyCanCreate($user)) {
            return redirect()->route('events.create');
        }

        return view('organizer.become', ['state' => self::stateFor($user)]);
    }

    public function store(Request $request)
    {
        $user = $request->user();

        if ($this->alreadyCanCreate($user)) {
            return redirect()->route('events.create');
        }

        if (self::stateFor($user) !== 'ok') {
            return redirect()->route('organizer.become');
        }

        $request->validate(
            ['accept_rules' => ['accepted']],
            ['accept_rules.accepted' => __('organizer.must_accept')]
        );

        $acceptedAt = now();

        // Прямое присваивание + save() — чтобы сработал UserObserver (включает уведомления о записях игроков).
        $user->role = 'organizer';
        $user->organizer_rules_accepted_at = $acceptedAt;
        $user->save();

        AdminAuditLogger::log(
            'user.role.self_assign',
            'user',
            (string) $user->id,
            ['old_role' => 'user', 'new_role' => 'organizer', 'rules_accepted_at' => $acceptedAt->toIso8601String()],
            'самоназначение организатором, согласие с правилами ' . $acceptedAt->format('d.m.Y H:i') . ' UTC',
            $request
        );

        $this->notifyAdmins($user);

        return redirect()->route('events.create');
    }

    /** ok — можно предложить роль; need_birth_date — нет даты рождения; minor — младше 18. */
    public static function stateFor(User $user): string
    {
        $age = $user->ageYears();
        if ($age === null) {
            return 'need_birth_date';
        }

        return $age < self::ADULT_AGE ? 'minor' : 'ok';
    }

    private function alreadyCanCreate(User $user): bool
    {
        return in_array((string) ($user->role ?? 'user'), ['admin', 'organizer', 'staff'], true);
    }

    private function notifyAdmins(User $user): void
    {
        try {
            $user->loadMissing('city');
            $name = trim("{$user->last_name} {$user->first_name}") ?: ($user->name ?: ('#' . $user->id));
            $city = $user->city->name ?? null;
            $title = '🏐 ' . $name . ' (id ' . $user->id . ($city ? ', ' . $city : '') . ') стал организатором';
            $url = route('admin.users.show', $user);

            foreach (User::query()->where('role', 'admin')->pluck('id') as $adminId) {
                app(UserNotificationService::class)->create(
                    userId:   (int) $adminId,
                    type:     'organizer_self_assigned',
                    title:    $title,
                    body:     'Роль выдана автоматически после согласия с правилами организаторов.',
                    payload:  ['button_text' => 'Открыть профиль игрока', 'button_url' => $url, 'user_id' => $user->id],
                    channels: ['in_app', 'telegram', 'vk', 'max'],
                );
            }
        } catch (\Throwable $e) {
            Log::warning('OrganizerBecomeController notify failed: ' . $e->getMessage());
        }
    }
}
