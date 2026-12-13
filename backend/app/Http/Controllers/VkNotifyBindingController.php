<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VkNotifyBindingController extends Controller
{
    public function generate(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);

        $vkBotLink = trim((string) config('services.vk.bot_link', ''));
        if ($vkBotLink === '') {
            return response()->json([
                'ok' => false,
                'message' => __('VK_BOT_LINK не настроен.'),
            ], 500);
        }

        DB::table('vk_notify_bindings')
            ->where('user_id', (int) $user->id)
            ->whereNull('used_at')
            ->delete();

        $token = Str::random(48);
        $command = 'notify_' . $token;

        DB::table('vk_notify_bindings')->insert([
            'user_id' => (int) $user->id,
            'token' => $token,
            'expires_at' => now()->addMinutes(15),
            'used_at' => null,
            'vk_user_id' => null,
            'raw_update' => null,
            'created_by_admin_id' => \App\Support\ImpersonationBindGuard::adminId(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'ok' => true,
            'link' => self::refLink($vkBotLink, $command),
            'command' => $command,
            'expires_in' => 900,
        ]);
    }

    /**
     * Ссылка с ref: https://vk.me/club<id>?ref=notify_<токен>&ref_source=site — VK передаёт ref боту в message_new.
     * Из VK_BOT_LINK вида vk.com/im/convo/-<id> берём id сообщества; vk.me/... используем как есть; иначе — ссылка без ref.
     */
    public static function refLink(string $botLink, string $command): string
    {
        $base = null;
        if (preg_match('#^https?://vk\.me/[A-Za-z0-9_.]+#i', $botLink, $m)) {
            $base = $m[0];
        } elseif (preg_match('#-(\d+)#', $botLink, $m)) {
            $base = 'https://vk.me/club' . $m[1];
        }

        return $base ? $base . '?ref=' . $command . '&ref_source=site' : $botLink;
    }

    public function disconnect(Request $request)
    {
        $user = $request->user();
        abort_unless($user, 401);

        DB::table('users')
            ->where('id', (int) $user->id)
            ->update([
                'vk_notify_user_id' => null,
                'vk_notify_linked_at' => null,
                'updated_at' => now(),
            ]);

        DB::table('vk_notify_bindings')
            ->where('user_id', (int) $user->id)
            ->whereNull('used_at')
            ->delete();

        return back()->with('status', __('Уведомления во VK отключены ✅'));
    }
}