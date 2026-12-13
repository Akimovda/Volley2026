<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Приглашение организатора/помощника/тренера, дающее допуск в обход диапазона рейтинга (только этому игроку и этой игре, до её начала)
        if (Schema::hasTable('event_invites') && !Schema::hasColumn('event_invites', 'grants_admission')) {
            Schema::table('event_invites', function (Blueprint $table) {
                $table->boolean('grants_admission')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('event_invites', 'grants_admission')) {
            Schema::table('event_invites', fn (Blueprint $t) => $t->dropColumn('grants_admission'));
        }
    }
};
