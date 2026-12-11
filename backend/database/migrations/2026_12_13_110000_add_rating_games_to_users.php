<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Этап 5: число учтённых в рейтинге матчей по направлению (для «≈» и подсказки «игр в рейтинге пока нет»). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->unsignedInteger('classic_rating_games')->default(0);
            $t->unsignedInteger('beach_rating_games')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['classic_rating_games', 'beach_rating_games']);
        });
    }
};
