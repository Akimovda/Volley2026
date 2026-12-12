<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Журнал «Пересчёт рейтинга»: у кого и как изменился рейтинг при пересчёте истории (для ленты и графика). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('player_rating_recalcs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 16);
            $t->decimal('rating_before', 4, 2);
            $t->decimal('rating_after', 4, 2);
            $t->boolean('notified')->default(false);
            $t->timestamp('applied_at');
            $t->timestamps();
            $t->index(['user_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_rating_recalcs');
    }
};
