<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Этап 5. Якоря рейтинга (заявленный/ручной рейтинг с датой — точки отсчёта для пересчёта истории игр),
 * итог последнего пересчёта по игроку (для уведомлений этапа 7), признак «предварительный» у users.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('player_rating_anchors', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('direction', 8);
            $t->decimal('rating', 3, 2)->nullable();      // null — рейтинг сброшен
            $t->string('source', 16);                      // self | test | organizer | migration
            $t->timestamp('effective_from');
            $t->unsignedBigInteger('set_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['user_id', 'direction', 'effective_from']);
        });

        Schema::create('player_rating_recalc', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('direction', 8);
            $t->unsignedSmallInteger('level_before')->nullable();
            $t->unsignedSmallInteger('level_after')->nullable();
            $t->decimal('rating_before', 3, 2)->nullable();
            $t->decimal('rating_after', 3, 2)->nullable();
            $t->unsignedInteger('games_counted')->default(0);
            $t->decimal('sigma', 6, 3)->nullable();
            $t->boolean('provisional')->default(false);
            $t->timestamp('calculated_at')->useCurrent();
            $t->unique(['user_id', 'direction']);
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('classic_rating_provisional')->default(false);
            $t->boolean('beach_rating_provisional')->default(false);
        });

        $epoch = '2000-01-01 00:00:00';
        $n = 0;
        foreach (['classic', 'beach'] as $d) {
            $withJournal = DB::table('player_rating_adjustments')->where('direction', $d)->distinct()->pluck('user_id')->all();
            // 1) пользователи без журнала — текущий рейтинг как исходная точка отсчёта
            DB::table('users')->whereNotNull("{$d}_rating")->orderBy('id')->chunkById(500, function ($rows) use ($d, $epoch, $withJournal, &$n) {
                $ins = [];
                foreach ($rows as $u) {
                    if (in_array($u->id, $withJournal, true)) {
                        continue;
                    }
                    $src = $u->{"{$d}_rating_source"};
                    $ins[] = ['user_id' => $u->id, 'direction' => $d, 'rating' => $u->{"{$d}_rating"},
                        'source' => ($src && $src !== 'games') ? $src : 'migration', 'effective_from' => $epoch];
                }
                if ($ins) {
                    DB::table('player_rating_anchors')->insert($ins);
                    $n += count($ins);
                }
            });
            // 2) с журналом — исходная точка (rating_before первой записи) + все правки по датам
            $first = [];
            foreach (DB::table('player_rating_adjustments')->where('direction', $d)->whereIn('action', ['set', 'revert'])->orderBy('id')->get() as $a) {
                if (!isset($first[$a->user_id]) && $a->rating_before !== null) {
                    DB::table('player_rating_anchors')->insert(['user_id' => $a->user_id, 'direction' => $d, 'rating' => $a->rating_before,
                        'source' => 'migration', 'effective_from' => $epoch]);
                    $n++;
                }
                $first[$a->user_id] = true;
                if ($a->source === 'games') {
                    continue;
                }
                DB::table('player_rating_anchors')->insert(['user_id' => $a->user_id, 'direction' => $d, 'rating' => $a->rating_after,
                    'source' => $a->source, 'effective_from' => $a->created_at, 'set_by' => $a->set_by]);
                $n++;
            }
        }
        echo "  якорей рейтинга создано: $n\n";
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['classic_rating_provisional', 'beach_rating_provisional']);
        });
        Schema::dropIfExists('player_rating_recalc');
        Schema::dropIfExists('player_rating_anchors');
    }
};
