<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Обезличенные хеши идентификаторов входа удалённого аккаунта с активным баном / неоплаченным
 * наличным долгом. Ничего другого о удалённом аккаунте здесь нет (ни имени, ни id аккаунта).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('debtor_identity_hashes', function (Blueprint $table) {
            $table->id();
            $table->string('capture_key', 36)->index();   // одна группа = одно удаление
            $table->string('id_type', 16);                // tg|vk|max|yandex|google|apple|phone|email
            $table->string('id_hash', 64)->index();       // HMAC-SHA256 (ключ приложения)
            $table->json('restrictions')->nullable();     // снимок банов: id, scope, organizer_id, ends_at, event_ids, reason
            $table->json('payment_ids')->nullable();      // неоплаченные наличные платежи
            $table->json('organizer_ids')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debtor_identity_hashes');
    }
};
