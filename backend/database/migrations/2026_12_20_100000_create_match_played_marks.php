<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // «Кто играл»: отметки организатора по составу команды в матче (основа F5 модели рейтинга). Есть строки — состав матча известен.
        Schema::create('match_played_marks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('match_id');
            $t->unsignedBigInteger('team_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedSmallInteger('set_number')->default(0);   // 0 — состав на весь матч, 1..N — состав в конкретной партии
            $t->unsignedBigInteger('marked_by_user_id')->nullable();
            $t->timestamps();
            $t->unique(['match_id', 'team_id', 'user_id', 'set_number']);
            $t->index('match_id');
        });

        // Состав команды «кто играет» по умолчанию (страница команды): действует во всех матчах команды, где нет отметок по матчу
        Schema::create('team_played_defaults', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('team_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('marked_by_user_id')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'user_id']);
        });

        // Напоминания «Отметьте, кто играл»: одно уведомление после мероприятия + через 24 ч + через 3 дня, дальше не напоминаем
        Schema::create('match_played_asks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('event_id');
            $t->unsignedBigInteger('occurrence_id')->nullable();
            $t->timestamp('first_at')->nullable();
            $t->timestamp('remind24_at')->nullable();
            $t->timestamp('remind3d_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->unique(['event_id', 'occurrence_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_played_defaults');
        Schema::dropIfExists('match_played_asks');
        Schema::dropIfExists('match_played_marks');
    }
};
