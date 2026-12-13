<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('event_invites')) {
            Schema::create('event_invites', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('event_id')->index();
                $table->unsignedBigInteger('occurrence_id');
                $table->unsignedBigInteger('from_user_id')->index();
                $table->unsignedBigInteger('to_user_id')->index();
                $table->string('source', 16);               // area | city | search
                $table->string('status', 16)->default('sent'); // sent | registered
                $table->timestamp('sent_at')->useCurrent();
                $table->timestamp('registered_at')->nullable();
                $table->timestamps();
                $table->unique(['occurrence_id', 'to_user_id']);
                $table->index(['from_user_id', 'sent_at']);
                $table->index(['to_user_id', 'sent_at']);
            });
        }

        // Геопозиция игрока для «рядом» (только при включённом согласии): координаты округлены до ~1 км (0.01°)
        if (!Schema::hasTable('user_geo')) {
            Schema::create('user_geo', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->decimal('lat', 6, 2);
                $table->decimal('lng', 6, 2);
                $table->timestamp('updated_at')->useCurrent()->index();
            });
        }
        if (!Schema::hasColumn('users', 'geo_sharing')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('geo_sharing')->default(false);
            });
        }

        if (!Schema::hasColumn('users', 'accept_invites')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('accept_invites')->default(true);
            });
        }

        // источник подключения VK (card | after_signup | settings) — для замера, как у Telegram
        if (!Schema::hasColumn('vk_notify_bindings', 'source')) {
            Schema::table('vk_notify_bindings', function (Blueprint $table) {
                $table->string('source', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_invites');
        Schema::dropIfExists('user_geo');
        if (Schema::hasColumn('vk_notify_bindings', 'source')) {
            Schema::table('vk_notify_bindings', fn (Blueprint $t) => $t->dropColumn('source'));
        }
        if (Schema::hasColumn('users', 'geo_sharing')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('geo_sharing'));
        }
        if (Schema::hasColumn('users', 'accept_invites')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('accept_invites'));
        }
    }
};
