<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Допуск по «надёжной силе»: подтверждённое значение рейтинга игрока по направлению (организатором с правом, админом,
 * при миграции). Для допуска неподтверждённый прирост самооценки учитывается не сразу: effective = min(рейтинг,
 * max(подтверждённое, 3.00 + (рейтинг − 3.00)·n/5)) при n < 5 учтённых матчей. Существующие игроки на момент запуска
 * считаются подтверждёнными: значение = текущий рейтинг (для строк без рейтинга, но с уровнем — середина уровня).
 */
return new class extends Migration {
    private const MID = [1 => 1.25, 2 => 1.75, 3 => 2.25, 4 => 3.00, 5 => 3.75, 6 => 4.50, 7 => 5.50, 8 => 6.50];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->decimal('classic_rating_confirmed_value', 3, 2)->nullable()->after('classic_rating_confirmed_by');
            $table->decimal('beach_rating_confirmed_value', 3, 2)->nullable()->after('beach_rating_confirmed_by');
        });

        foreach (['classic', 'beach'] as $d) {
            DB::statement("UPDATE users SET {$d}_rating_confirmed_value = {$d}_rating WHERE {$d}_rating IS NOT NULL");
            foreach (self::MID as $level => $mid) {
                DB::statement("UPDATE users SET {$d}_rating_confirmed_value = {$mid} WHERE {$d}_rating IS NULL AND {$d}_level = {$level}");
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['classic_rating_confirmed_value', 'beach_rating_confirmed_value']);
        });
    }
};
