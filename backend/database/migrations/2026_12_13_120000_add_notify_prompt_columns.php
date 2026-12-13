<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'max_notify_linked_at')) {
                $table->timestamp('max_notify_linked_at')->nullable();
            }
            if (!Schema::hasColumn('users', 'notify_card_hidden_until')) {
                $table->timestamp('notify_card_hidden_until')->nullable();
            }
            if (!Schema::hasColumn('users', 'notify_card_dismiss_count')) {
                $table->unsignedSmallInteger('notify_card_dismiss_count')->default(0);
            }
            if (!Schema::hasColumn('users', 'notify_line_shown_at')) {
                $table->timestamp('notify_line_shown_at')->nullable();
            }
        });

        // источник подключения (card | after_signup | settings) — вместе с токеном ссылки
        if (!Schema::hasColumn('telegram_notify_bindings', 'source')) {
            Schema::table('telegram_notify_bindings', function (Blueprint $table) {
                $table->string('source', 16)->nullable();
            });
        }

        DB::statement("UPDATE users SET max_notify_linked_at = max_linked_at WHERE max_chat_id IS NOT NULL AND max_chat_id <> '' AND max_notify_linked_at IS NULL AND max_linked_at IS NOT NULL");
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['max_notify_linked_at', 'notify_card_hidden_until', 'notify_card_dismiss_count', 'notify_line_shown_at'] as $c) {
                if (Schema::hasColumn('users', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        if (Schema::hasColumn('telegram_notify_bindings', 'source')) {
            Schema::table('telegram_notify_bindings', fn (Blueprint $t) => $t->dropColumn('source'));
        }
    }
};
