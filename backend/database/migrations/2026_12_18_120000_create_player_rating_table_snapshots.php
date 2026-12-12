<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Полный снимок таблиц рейтинговой статистики до пересчёта (история матчей, карьера, пары, соперники, сезоны) — для точного отката. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('player_rating_table_snapshots', function (Blueprint $t) {
            $t->id();
            $t->string('batch', 32);
            $t->string('table_name', 64);
            $t->jsonb('rows');
            $t->timestamp('created_at')->nullable();
            $t->unique(['batch', 'table_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_rating_table_snapshots');
    }
};
