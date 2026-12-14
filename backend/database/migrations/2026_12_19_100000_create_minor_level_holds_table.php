<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Подростки с неподтверждённым уровнем выше «Средний»: запись «на подтверждении организатора» (место держится).
 * Одна строка = одна запись (event_registrations или участник команды). status:
 * held (ждёт решения) | allowed (организатор разрешил) | auto (разрешение уже было у этого организатора) |
 * rejected (отклонено, запись снята) | withdrawn (игрок сам снялся). Разрешение организатора = любая строка allowed/auto
 * по паре (organizer, user, direction) — действует на его мероприятия, пока уровень не подтверждён.
 * Напоминания (24 ч / 3 ч до начала) и запрос «подтвердите уровень» после мероприятия — отдельные отметки времени.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('minor_level_holds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organizer_id');
            $t->unsignedBigInteger('user_id');
            $t->string('direction', 8);
            $t->unsignedBigInteger('event_id');
            $t->unsignedBigInteger('occurrence_id')->nullable();
            $t->unsignedBigInteger('registration_id')->nullable();
            $t->unsignedBigInteger('team_member_id')->nullable();
            $t->string('status', 16)->default('held');
            $t->timestamp('starts_at')->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('remind24_at')->nullable();
            $t->timestamp('remind3_at')->nullable();
            $t->timestamp('review_asked_at')->nullable();
            $t->timestamp('review_reminded_at')->nullable();
            $t->timestamp('review_done_at')->nullable();
            $t->timestamps();

            $t->index(['organizer_id', 'user_id', 'direction']);
            $t->index('registration_id');
            $t->index('team_member_id');
            $t->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minor_level_holds');
    }
};
