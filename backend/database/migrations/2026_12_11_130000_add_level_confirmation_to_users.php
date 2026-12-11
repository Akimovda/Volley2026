<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Подтверждение уровня подростка (решение 11.12, вариант Б): classic/beach_level_confirmed_at/by.
 * Всем текущим игрокам с уровнем confirmed_at = now() — существующие уровни считаем подтверждёнными.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('classic_level_confirmed_at')->nullable();
            $t->unsignedBigInteger('classic_level_confirmed_by')->nullable();
            $t->timestamp('beach_level_confirmed_at')->nullable();
            $t->unsignedBigInteger('beach_level_confirmed_by')->nullable();
        });

        $c = DB::table('users')->whereNotNull('classic_level')->update(['classic_level_confirmed_at' => now()]);
        $b = DB::table('users')->whereNotNull('beach_level')->update(['beach_level_confirmed_at' => now()]);
        echo "  подтверждено существующих уровней: классика $c, пляж $b\n";

        $pending = DB::table('users')->where(function ($q) {
            $q->where(fn ($w) => $w->where('classic_level', '>', 4)->whereNull('classic_level_confirmed_at'))
              ->orWhere(fn ($w) => $w->where('beach_level', '>', 4)->whereNull('beach_level_confirmed_at'));
        })->whereNotNull('birth_date')->whereRaw("birth_date > (CURRENT_DATE - INTERVAL '18 years')")->count();
        echo "  требуют подтверждения после миграции: $pending\n";
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['classic_level_confirmed_at', 'classic_level_confirmed_by', 'beach_level_confirmed_at', 'beach_level_confirmed_by']);
        });
    }
};
