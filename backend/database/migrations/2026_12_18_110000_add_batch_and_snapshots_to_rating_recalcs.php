<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Партия пересчёта (для отдельной рассылки и точечного отката) и снимок рейтингов игроков до пересчёта. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('player_rating_recalcs', function (Blueprint $t) {
            $t->string('batch', 32)->nullable()->after('direction')->index();
        });
        Schema::create('player_rating_snapshots', function (Blueprint $t) {
            $t->id();
            $t->string('batch', 32);
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->jsonb('data');
            $t->timestamp('created_at')->nullable();
            $t->unique(['batch', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_rating_snapshots');
        Schema::table('player_rating_recalcs', function (Blueprint $t) {
            $t->dropColumn('batch');
        });
    }
};
