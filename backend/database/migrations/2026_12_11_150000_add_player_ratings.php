<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Рейтинг игрока 1.00–7.00 (классика и пляж отдельно). users.*_level остаётся кэшем: = уровень шкалы платформы по рейтингу.
 * Заполнение: у кого есть уровень — рейтинг = середина диапазона уровня (source=migration).
 * Колонки подтверждения подростка этапа 1 (*_level_confirmed_*) переименовываются в *_rating_confirmed_* с сохранением данных.
 * Журнал правок: player_rating_adjustments (видят только организаторы и админ).
 */
return new class extends Migration
{
    /** Середина диапазона уровня шкалы платформы по умолчанию. */
    private const MID = [1 => '1.25', 2 => '1.75', 3 => '2.25', 4 => '3.00', 5 => '3.75', 6 => '4.50', 7 => '5.50', 8 => '6.50'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            foreach (['classic', 'beach'] as $d) {
                $t->renameColumn("{$d}_level_confirmed_at", "{$d}_rating_confirmed_at");
                $t->renameColumn("{$d}_level_confirmed_by", "{$d}_rating_confirmed_by");
            }
        });
        Schema::table('users', function (Blueprint $t) {
            foreach (['classic', 'beach'] as $d) {
                $t->decimal("{$d}_rating", 3, 2)->nullable();
                $t->string("{$d}_rating_source", 16)->nullable(); // self | test | organizer | games | migration
                $t->timestamp("{$d}_rating_updated_at")->nullable();
            }
        });

        Schema::create('player_rating_adjustments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('direction', 8); // classic | beach
            $t->decimal('rating_before', 3, 2)->nullable();
            $t->decimal('rating_after', 3, 2)->nullable();
            $t->string('source', 16);
            $t->string('action', 8); // set | confirm | revert
            $t->unsignedBigInteger('set_by')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unsignedBigInteger('reverted_by')->nullable();
            $t->timestamp('reverted_at')->nullable();
            $t->unsignedBigInteger('revert_of_id')->nullable();
            $t->jsonb('meta')->nullable(); // подтверждение до/после — нужно для отката
            $t->index(['user_id', 'direction', 'id']);
        });

        $total = 0;
        foreach (['classic', 'beach'] as $d) {
            foreach (self::MID as $level => $mid) {
                $n = DB::table('users')->where("{$d}_level", $level)->whereNull("{$d}_rating")->update([
                    "{$d}_rating" => $mid, "{$d}_rating_source" => 'migration', "{$d}_rating_updated_at" => now(),
                ]);
                $total += $n;
                echo "  {$d}: уровень $level → рейтинг $mid: $n\n";
            }
        }
        echo "  рейтинг заполнен у $total записей (классика+пляж)\n";
        $cnt = fn ($d) => DB::table('users')->whereNotNull("{$d}_level")->whereNull("{$d}_rating")->count();
        echo "  осталось с уровнем без рейтинга: классика {$cnt('classic')}, пляж {$cnt('beach')}\n";
    }

    public function down(): void
    {
        Schema::dropIfExists('player_rating_adjustments');
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn(['classic_rating', 'classic_rating_source', 'classic_rating_updated_at', 'beach_rating', 'beach_rating_source', 'beach_rating_updated_at']);
        });
        Schema::table('users', function (Blueprint $t) {
            foreach (['classic', 'beach'] as $d) {
                $t->renameColumn("{$d}_rating_confirmed_at", "{$d}_level_confirmed_at");
                $t->renameColumn("{$d}_rating_confirmed_by", "{$d}_level_confirmed_by");
            }
        });
        echo "  рейтинги удалены (users.*_level — кэш, остаётся как есть)\n";
    }
};
