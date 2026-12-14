<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserNotificationChannel;
use App\Services\TelegramChannelChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Общий Telegram-канал платформы для анонсов: включение/выключение, запрет организаторам, последние посты. */
class AdminPlatformChannelController extends Controller
{
    public function index(): View
    {
        $channels = UserNotificationChannel::query()->where('is_platform', true)->orderBy('id')->get();

        $bans = DB::table('platform_channel_bans as b')
            ->join('users as u', 'u.id', '=', 'b.user_id')
            ->orderByDesc('b.id')
            ->get(['b.id', 'b.user_id', 'b.reason', 'b.created_at', 'u.name', 'u.email']);

        $posts = DB::table('event_channel_messages as m')
            ->join('user_notification_channels as c', 'c.id', '=', 'm.channel_id')
            ->join('events as e', 'e.id', '=', 'm.event_id')
            ->leftJoin('users as o', 'o.id', '=', 'e.organizer_id')
            ->where('c.is_platform', true)
            ->orderByDesc('m.id')
            ->limit(50)
            ->get([
                'm.id', 'm.event_id', 'm.occurrence_id', 'm.platform', 'm.external_chat_id', 'm.external_message_id', 'm.sent_at',
                'm.announcement_finalized_at', 'c.meta as channel_meta', 'c.title as channel_title',
                'e.title as event_title', 'e.organizer_id', 'o.name as organizer_name',
            ])
            ->map(function ($p) {
                $meta = json_decode((string) $p->channel_meta, true) ?: [];
                $p->url = UserNotificationChannel::postUrl((string) $p->platform, (string) $p->external_chat_id, $meta['username'] ?? null, $p->external_message_id);

                return $p;
            });

        $skips = DB::table('channel_publish_logs as l')
            ->join('user_notification_channels as c', 'c.id', '=', 'l.channel_id')
            ->join('events as e', 'e.id', '=', 'l.event_id')
            ->where('c.is_platform', true)->where('l.action', 'skip')->where('l.meta', 'like', '%platform_channel_%')
            ->orderByDesc('l.id')->limit(10)
            ->get(['l.created_at', 'l.event_id', 'e.title', 'l.meta']);

        return view('admin.platform_channel', [
            'channels' => $channels,
            'bans'     => $bans,
            'posts'    => $posts,
            'skips'    => $skips,
            'check'    => session('platform_check', []),
        ]);
    }

    /** Подключить общий канал (Telegram или MAX): проверяем, что системный бот состоит в чате и может писать. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'in:telegram,max'],
            'chat_id'  => ['required', 'string', 'max:191', 'regex:/^-?\d+$|^@[A-Za-z0-9_]{5,}$/'],
            'title'    => ['nullable', 'string', 'max:191'],
        ]);

        $channel = UserNotificationChannel::query()->firstOrNew([
            'user_id' => (int) $request->user()->id, 'platform' => $data['platform'], 'chat_id' => $data['chat_id'],
        ]);
        $channel->forceFill([
            'title'            => $data['title'] ?: ($channel->title ?: $data['chat_id']),
            'bot_type'         => 'system',
            'is_platform'      => true,
            'platform_enabled' => false, // включается отдельно, после проверки бота
        ]);

        // проверяем до того, как считать канал рабочим
        $res = $this->probe($channel);
        if (($res['level'] ?? 'error') === 'error') {
            return back()->withInput()->with('error', 'Канал не подключён: ' . ($res['message'] ?? 'бот не видит чат'));
        }
        $channel->is_verified = true;
        $channel->verified_at = now();
        $channel->save();

        return back()->with('status', 'Канал добавлен как общий (выключен — включите ниже). ' . ($res['message'] ?? ''));
    }

    /** Telegram — TelegramChannelChecker; MAX — бот должен видеть чат (GET /chats/{id}). */
    private function probe(UserNotificationChannel $channel): array
    {
        if ($channel->platform === 'telegram') {
            return app(TelegramChannelChecker::class)->check($channel);
        }
        $token = (string) config('services.max.bot_token');
        if ($token === '') {
            return ['level' => 'error', 'message' => 'не настроен services.max.bot_token'];
        }
        try {
            $r = \Illuminate\Support\Facades\Http::withHeaders(['Authorization' => $token])->timeout(15)
                ->get(config('services.max.api_base_url') . '/chats/' . urlencode((string) $channel->chat_id));
        } catch (\Throwable $e) {
            return ['level' => 'warn', 'message' => 'MAX недоступен, повторите проверку позже'];
        }
        if (!$r->ok()) {
            return ['level' => 'error', 'message' => 'бот не видит этот чат MAX (HTTP ' . $r->status() . ') — добавьте бота в группу администратором'];
        }
        $title = (string) ($r->json('title') ?? '');
        if ($title !== '' && !$channel->exists) {
            $channel->title = $channel->title === $channel->chat_id ? $title : $channel->title;
        }

        return ['level' => 'ok', 'message' => 'бот видит чат' . ($title !== '' ? " «{$title}»" : '')];
    }

    public function toggle(Request $request, UserNotificationChannel $channel): RedirectResponse
    {
        abort_unless($channel->is_platform, 404);
        $channel->platform_enabled = $request->boolean('enabled');
        $channel->save();

        return back()->with('status', $channel->platform_enabled ? 'Общий канал включён: он виден организаторам.' : 'Общий канал выключен: новые анонсы в него не уходят.');
    }

    public function check(UserNotificationChannel $channel): RedirectResponse
    {
        abort_unless($channel->is_platform, 404);
        $res = $this->probe($channel);

        return back()->with('platform_check', [$channel->id => $res]);
    }

    /** Убрать признак «общий» (строка и посты остаются у владельца). */
    public function detach(UserNotificationChannel $channel): RedirectResponse
    {
        abort_unless($channel->is_platform, 404);
        $channel->forceFill(['is_platform' => false, 'platform_enabled' => true])->save();

        return back()->with('status', 'Канал больше не общий.');
    }

    public function ban(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user' => ['required', 'string', 'max:191'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $q = trim($data['user']);
        $user = ctype_digit($q) ? User::query()->find((int) $q) : User::query()->where('email', $q)->first();
        if (!$user) {
            return back()->withInput()->with('error', 'Пользователь не найден (укажите id или email).');
        }
        DB::table('platform_channel_bans')->updateOrInsert(
            ['user_id' => (int) $user->id],
            ['banned_by' => (int) $request->user()->id, 'reason' => $data['reason'] ?? null, 'updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('status', "Организатору {$user->name} (#{$user->id}) общий канал запрещён.");
    }

    public function unban(int $userId): RedirectResponse
    {
        DB::table('platform_channel_bans')->where('user_id', $userId)->delete();

        return back()->with('status', 'Запрет снят.');
    }
}
