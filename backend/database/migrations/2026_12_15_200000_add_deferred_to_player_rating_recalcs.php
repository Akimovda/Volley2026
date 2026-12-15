<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('player_rating_recalcs', function (Blueprint $t) {
            $t->boolean('deferred')->default(false);   // смена уровня подавлена окном уведомлений — решить по окончании окна
        });
    }

    public function down(): void
    {
        Schema::table('player_rating_recalcs', function (Blueprint $t) {
            $t->dropColumn('deferred');
        });
    }
};
