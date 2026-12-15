<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Решение сообщества 15.12: для подростков нет отдельных правил по рейтингу и уровню.
 * Убираем поток «на подтверждении организатора по уровню» (minor_level_holds) и учёт попыток записи с неподтверждённым
 * уровнем (organizer_minor_level_asks). Настройка организатора «с одобрения / строго 18+» (organizer_minor_approvals) остаётся.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('minor_level_holds');
        Schema::dropIfExists('organizer_minor_level_asks');
    }

    public function down(): void
    {
        // необратимо: данные потока удалены осознанно
    }
};
