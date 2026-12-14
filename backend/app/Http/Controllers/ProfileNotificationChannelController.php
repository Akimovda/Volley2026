<?php

namespace App\Http\Controllers;

use App\Models\ChannelBindRequest;
use App\Models\UserNotificationChannel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileNotificationChannelController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        $this->ensureCanManageChannels($user);

        $channels = UserNotificationChannel::query()
            ->where('user_id', (int) $user->id)
            ->orderByDesc('is_verified')
            ->orderBy('platform')
            ->orderBy('title')
            ->get();

        $bindRequests = ChannelBindRequest::query()
            ->where('user_id', (int) $user->id)
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('profile.notification-channels', [
            'channels'                   => $channels,
            'bindRequests'               => $bindRequests,
            'isPro'                      => $user->isOrganizerPro(),
            'personalBots'               => $channels->where('bot_type', 'user')
                ->filter(fn ($c) => !empty($c->user_bot_username))
                ->groupBy('platform')
                ->map(fn ($g) => $g->first()->user_bot_username),
            'notifyPlayerRegistrations'  => (bool) ($user->notify_player_registrations ?? false),
        ]);
    }

    /** GET …/state — отпечаток подключений пользователя: страница опрашивает его и перезагружается, когда привязка завершилась в мессенджере. */
    public function state(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        abort_unless($user, 401);

        $channels = UserNotificationChannel::query()->where('user_id', (int) $user->id)->orderBy('id')
            ->get(['id', 'platform', 'chat_id', 'is_verified'])
            ->map(fn ($c) => [$c->id, $c->platform, $c->chat_id, (bool) $c->is_verified])->all();
        $fresh = \App\Models\User::query()->whereKey($user->id)->first(['telegram_notify_chat_id', 'vk_notify_user_id', 'max_chat_id']);

        return response()->json(['sig' => md5(json_encode([$channels, $fresh?->only(['telegram_notify_chat_id', 'vk_notify_user_id', 'max_chat_id'])]))]);
    }

    public function createBind(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        $this->ensureCanManageChannels($user);

        $data = $request->validate([
            'platform' => ['required', 'string', 'in:telegram,vk,max'],
            'title' => ['nullable', 'string', 'max:255'],
        ]);

        $platform = (string) $data['platform'];
        $title = trim((string) ($data['title'] ?? ''));

        $token = Str::random(32);

        $bind = ChannelBindRequest::query()->create([
            'user_id' => (int) $user->id,
            'platform' => $platform,
            'token' => $token,
            'status' => 'pending',
            'expires_at' => Carbon::now()->addMinutes(30),
            'meta' => [
                'title' => $title !== '' ? $title : null,
                'created_from_profile' => true,
            ],
        ]);

        $instruction = $this->buildBindInstruction($platform, $token, $title);

        return redirect()
            ->to(route('profile.notification_channels') . '#bind-result')
            ->with('status', __('Ссылка для привязки канала создана. Следуйте инструкции ниже.'))
            ->with('bind_request_id', $bind->id)
            ->with('bind_instruction', $instruction);
    }

    public function destroy(Request $request, UserNotificationChannel $channel): RedirectResponse
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        $this->ensureCanManageChannels($user);

        if ((int) $channel->user_id !== (int) $user->id) {
            abort(403);
        }

        // общий канал платформы убирается только в админке (его используют все организаторы)
        if ($channel->is_platform) {
            return redirect()->route('profile.notification_channels')
                ->with('error', __('Это общий канал платформы — он убирается в админке («Общий канал анонсов»).'));
        }

        // канал был выбран для уведомлений о записях — возвращаем личные сообщения
        \App\Models\User::where('registration_notify_channel_id', $channel->id)
            ->update(['registration_notify_channel_id' => null, 'registration_notify_also_dm' => false, 'registration_notify_thread_id' => null]);

        $channel->delete();

        return redirect()
            ->route('profile.notification_channels')
            ->with('status', __('Канал уведомлений удалён.'));
    }

    /** POST /user/profile/notification-channels/{channel}/check — проверка канала/группы/темы (Telegram). */
    public function check(Request $request, UserNotificationChannel $channel): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        abort_unless($user && (int) $channel->user_id === (int) $user->id, 403);

        // номер темы: из формы (поле рядом с кнопкой), иначе — сохранённый у канала
        // пустое поле темы = тема канала (как при отправке), а не «без темы»
        $given = $request->input('thread_id');
        $raw   = ($given !== null && $given !== '') ? $given : (($channel->meta ?? [])['message_thread_id'] ?? null);

        return response()->json(app(\App\Services\TelegramChannelChecker::class)->check($channel, $raw));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        $this->ensureCanManageChannels($user);

        $data = $request->validate([
            'notify_player_registrations' => ['nullable', 'boolean'],
            'registration_channel_id'     => ['nullable', 'integer'],
            'registration_also_dm'        => ['nullable', 'boolean'],
            'registration_thread_id'      => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ]);

        $update = [
            'notify_player_registrations' => (bool) ($data['notify_player_registrations'] ?? false),
        ];

        // куда присылать уведомления о записях: пусто — личные сообщения бота; иначе — свой подтверждённый канал/группа
        if ($request->has('registration_channel_id')) {
            $channelId = (int) ($data['registration_channel_id'] ?? 0);
            if ($channelId > 0) {
                $ok = UserNotificationChannel::query()
                    ->where('id', $channelId)
                    ->where('user_id', (int) $user->id)
                    ->where('is_verified', true)
                    ->whereIn('platform', ['telegram', 'max'])
                    ->exists();
                if (!$ok) {
                    return redirect()->back()->withErrors(['registration_channel_id' => __('profile.notif_org_channel_invalid')]);
                }
            }
            $update['registration_notify_channel_id'] = $channelId > 0 ? $channelId : null;
            $update['registration_notify_also_dm']    = $channelId > 0 && (bool) ($data['registration_also_dm'] ?? false);

            // тема (топик) — только для Telegram-канала и только для того канала, к которому она относится:
            // при смене канала тема сбрасывается (номера тем у разных групп не связаны)
            $sameChannel = $channelId > 0 && (int) $user->registration_notify_channel_id === $channelId;
            $isTelegram  = $channelId > 0 && UserNotificationChannel::where('id', $channelId)->value('platform') === 'telegram';
            $thread      = ($sameChannel && $isTelegram && isset($data['registration_thread_id'])) ? (int) $data['registration_thread_id'] : null;
            $update['registration_notify_thread_id'] = $thread;
        }

        $user->update($update);

        return redirect()
            ->back()
            ->with('status', __('Настройки уведомлений сохранены.'));
    }

    private function ensureCanManageChannels($user): void
    {
        if (!$user) {
            abort(403);
        }

        $role = (string) ($user->role ?? 'user');

        if (!in_array($role, ['admin', 'organizer', 'staff'], true)) {
            \App\Services\EventAccessService::denyNonOrganizer($user);
        }
    }

    private function buildBindInstruction(string $platform, string $token, string $title = ''): array
    {
        $titleSuffix = $title !== '' ? " ({$title})" : '';
        $maxBotLink = rtrim((string) config('services.max.bot_link', ''), '/');
        $maxBotHandle = (string) config('services.max.bot_nick', '@VolleyEvents'); // бот ищется в MAX по нику

        return match ($platform) {
            'telegram' => [
                'platform' => 'telegram',
                'message' => __('Подключи бота в группу, супергруппу или канал Telegram.'),
                'button_text' => 'Подключить в группу',
                'link' => 'https://t.me/' . config('services.telegram.bot_username') . '?startgroup=bind_' . $token,
                'command' => null,
                'instruction' => implode("\n", [
                    '1. Нажми кнопку «Подключить в группу» — Telegram предложит выбрать группу.',
                    '2. Для канала: добавь бота как администратора вручную, затем отправь /start bind_' . $token . ' в канал.',
                    '3. После добавления бот завершит привязку автоматически.',
                    '4. Если в группе есть темы (форум) — отправь /topic в нужной теме, чтобы анонсы шли туда.',
                    '5. Обнови страницу профиля.',
                ]),
                'title' => $titleSuffix,
            ],

            'vk' => [
                'platform' => 'vk',
                'message' => __('Привяжи бота к беседе или группе VK для отправки анонсов.'),
                'button_text' => 'Открыть сообщество',
                'link' => (string) config('services.vk.bot_link', ''),
                'command' => 'bind_' . $token,
                'instruction' => implode("\n", [
                    '1. Добавь сообщество бота в нужную беседу VK.',
                    '2. Разреши сообществу доступ к сообщениям (если появится запрос).',
                    '3. Отправь в беседу: bind_' . $token,
                    '4. Бот подтвердит привязку. Обнови страницу профиля.',
                ]),
                'title' => $titleSuffix,
            ],


            'max' => [
                'platform' => 'max',
                'message' => __('В MAX нет автоматического выбора группы (как в Telegram), поэтому привязка идёт в два шага: сначала добавь бота в чат, затем выбери чат в личке с ботом.'),
                'button_text' => 'Открыть MAX',
                'link' => $maxBotLink !== '' ? ($maxBotLink . '?start=' . $token) : '',
                'command' => null,
                'instruction' => implode("\n", [
                    '1. Открой свой чат/группу в MAX и добавь туда бота' . ($maxBotHandle !== '' ? ' ' . $maxBotHandle . ' (найди его в поиске MAX по нику)' : '') . ' с правами администратора. Без этого шага список чатов будет пустым.',
                    '2. Нажми кнопку «Открыть MAX» ниже — откроется личный диалог с ботом.',
                    '3. Бот пришлёт список чатов, в которых он состоит, с номерами (1, 2, ...).',
                    '4. Отправь боту в этот же диалог номер нужного чата (например: 1).',
                    '5. Бот подтвердит привязку. Обнови страницу профиля — канал появится в списке справа.',
                ]),
                'title' => $titleSuffix,
            ],

            default => [
                'platform' => $platform,
                'message' => __('Ссылка для привязки создана.'),
                'button_text' => 'Открыть',
                'link' => '',
                'command' => 'bind_' . $token,
                'instruction' => 'Передай токен боту: bind_' . $token,
                'title' => $titleSuffix,
            ],
        };
    }
}
