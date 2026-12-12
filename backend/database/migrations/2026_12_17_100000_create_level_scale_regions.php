<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Привязка регионов к шкалам уровней: (страна, регион cities.region) → ключ шкалы региона (level_scales.owner_key).
 * Поведение не меняется: spb переносится как есть (RU + «Санкт-Петербург»/«Ленинградская область»);
 * intl остаётся правилом «страны вне RU/KZ/UZ» в коде, пока админ не привяжет страну явно.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('level_scale_regions', function (Blueprint $t) {
            $t->id();
            $t->string('scale_key', 40);
            $t->string('country_code', 2)->nullable();
            $t->string('region_name', 120)->nullable();
            $t->timestamps();
            $t->index('scale_key');
        });

        foreach (['Санкт-Петербург', 'Ленинградская область'] as $r) {
            DB::table('level_scale_regions')->insert([
                'scale_key' => 'spb', 'country_code' => 'RU', 'region_name' => $r,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('level_scale_regions');
    }
};
