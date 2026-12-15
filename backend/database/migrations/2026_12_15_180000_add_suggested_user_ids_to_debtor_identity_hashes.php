<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('debtor_identity_hashes', function (Blueprint $table) {
            $table->json('suggested_user_ids')->nullable();   // новые аккаунты, о которых админа уже уведомили (совпал только телефон/email)
        });
    }

    public function down(): void
    {
        Schema::table('debtor_identity_hashes', function (Blueprint $table) {
            $table->dropColumn('suggested_user_ids');
        });
    }
};
