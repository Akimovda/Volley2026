<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Снимок рейтингов для ежемесячного контрольного отчёта (изменения за месяц, смены уровня)
        Schema::create('rating_snapshots', function (Blueprint $t) {
            $t->id();
            $t->date('taken_on')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('direction', 10);
            $t->decimal('rating', 5, 2)->nullable();
            $t->unsignedSmallInteger('level')->nullable();
            $t->unsignedInteger('games')->default(0);
            $t->unique(['taken_on', 'user_id', 'direction']);
        });
        // Уведомления «Отметьте, кто играл» организаторам мероприятий с запасными: что и когда ушло (без повторов)
        Schema::create('played_reserve_notices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('kind', 10);   // first | remind
            $t->json('event_ids');
            $t->timestamp('sent_at')->nullable();
            $t->unique(['user_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('played_reserve_notices');
        Schema::dropIfExists('rating_snapshots');
    }
};
