<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Общий канал платформы для анонсов: обычная строка user_notification_channels (владелец — Дмитрий) с флагом is_platform.
 * Видна в списке каналов каждого организатора, пока platform_enabled=true и организатор не в platform_channel_bans.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('user_notification_channels', function (Blueprint $table) {
            $table->boolean('is_platform')->default(false)->after('is_verified');
            $table->boolean('platform_enabled')->default(true)->after('is_platform');
            $table->index('is_platform');
        });

        Schema::create('platform_channel_bans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('banned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
        });

        // Канал Дмитрия «VolleyPlay.Club» (-1001254514242) уже подключён его строкой — помечаем её общей.
        // Выключен до включения в админке (/admin/platform-channel).
        DB::table('user_notification_channels')
            ->where('user_id', 1)->where('platform', 'telegram')->where('chat_id', '-1001254514242')
            ->update(['is_platform' => true, 'platform_enabled' => false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_channel_bans');
        Schema::table('user_notification_channels', function (Blueprint $table) {
            $table->dropIndex(['is_platform']);
            $table->dropColumn(['is_platform', 'platform_enabled']);
        });
    }
};
