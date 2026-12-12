<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Brand;

/**
 * Тонкая обёртка над LevelScaleService для редакторов «своих названий и цветов» (организатор, бренд) и API приложения.
 * Редакторы пока работают с 8 уровнями шкалы платформы (названия и цвета; границы рейтинга — позже):
 * сохранение строит шкалу владельца с границами платформы.
 */
class LevelLabelService
{
    public const LEVELS = LevelScaleService::PLATFORM_LEVELS;

    /** @return int[] */
    public static function levelNumbers(): array
    {
        return LevelScaleService::levelNumbers();
    }

    private static function ownerScale(string $type, int $ownerId): ?array
    {
        return LevelScaleService::scaleOf($type, $ownerId);
    }

    /** @return array<int,array{name_ru:string,name_en:?string,short_ru:?string,short_en:?string,color:?string,text_color:?string}>|null  [1..8 => строка] */
    public static function scheme(string $type, int $ownerId): ?array
    {
        $scale = self::ownerScale($type, $ownerId);

        return $scale ? self::rowsFor($scale) : null;
    }

    /** Эффективная схема: организатор → текущий бренд (null, если своей нет). */
    public static function resolve(?int $organizerId = null): ?array
    {
        $scale = null;
        if ($organizerId) {
            $scale = self::ownerScale('organizer', $organizerId);
        }
        if (!$scale) {
            $brand = app()->bound(Brand::class) ? app(Brand::class) : null;
            $scale = $brand?->id ? self::ownerScale('brand', (int) $brand->id) : null;
        }

        return $scale ? self::rowsFor($scale) : null;
    }

    /** Строки по платформенным уровням 1..8 для шкалы владельца. */
    private static function rowsFor(array $scale): array
    {
        $rows = [];
        foreach (LevelScaleService::levelNumbers() as $l) {
            $it = LevelScaleService::itemForRating($scale, LevelScaleService::platformRatingFrom($l));
            $rows[$l] = [
                'name_ru' => $it['name_ru'], 'name_en' => $it['name_en'],
                'short_ru' => $it['short_ru'], 'short_en' => $it['short_en'],
                'color' => $it['color'], 'text_color' => $it['text_color'],
            ];
        }

        return $rows;
    }

    public static function name(int $level, ?int $organizerId, bool $short = false): ?string
    {
        if (!self::resolve($organizerId)) {
            return null;
        }

        return LevelScaleService::name($level, self::ctx($organizerId), $short);
    }

    /** Inline-style пилюли ('' если своей схемы нет или цвет не задан). */
    public static function pillStyle(int $level, ?int $organizerId): string
    {
        if (!self::resolve($organizerId)) {
            return '';
        }

        return LevelScaleService::pillStyle($level, self::ctx($organizerId));
    }

    private static function ctx(?int $organizerId): array
    {
        return ['organizer_id' => $organizerId];
    }

    /** Сохранить схему целиком; $rows = [1..8 => [...]]. Пустой набор — удалить схему. */
    public static function save(string $type, int $ownerId, array $rows, ?int $userId = null): void
    {
        if (!$rows) {
            LevelScaleService::delete($type, $ownerId, '', $userId);

            return;
        }
        $items = [];
        foreach (LevelScaleService::levelNumbers() as $l) {
            $r = $rows[$l] ?? null;
            if (!$r) {
                throw new \InvalidArgumentException('Нужны все ' . self::LEVELS . ' уровней.');
            }
            $items[] = [
                'rating_from' => LevelScaleService::platformRatingFrom($l),
                'name_ru' => $r['name_ru'], 'name_en' => $r['name_en'] ?? null,
                'short_ru' => $r['short_ru'] ?? null, 'short_en' => $r['short_en'] ?? null,
                'color' => $r['color'] ?? null, 'text_color' => $r['text_color'] ?? null,
            ];
        }
        LevelScaleService::save($type, $ownerId, '', $items, $userId);
    }

    /** Данные для API приложения: старые поля сохранены, добавлено rating_from у каждого уровня. */
    public static function payload(?int $organizerId): array
    {
        $scheme = self::resolve($organizerId);
        $levels = [];
        foreach (LevelScaleService::levelNumbers() as $l) {
            $r = $scheme[$l] ?? null;
            $levels[] = [
                'level' => $l,
                'name_ru' => $r['name_ru'] ?? level_name($l),
                'name_en' => $r['name_en'] ?? null,
                'short_ru' => $r['short_ru'] ?? null,
                'short_en' => $r['short_en'] ?? null,
                'color' => $r['color'] ?? level_color($l),
                'text_color' => $r['text_color'] ?? null,
                'rating_from' => (float) LevelScaleService::platformRatingFrom($l),
            ];
        }

        // Новое поле для клиентов, умеющих больше 8 уровней: шкала контекста целиком (границы «от», названия, цвета).
        $ctx = $organizerId ? ['organizer_id' => $organizerId] : [];
        $scale = array_map(fn ($it) => [
            'rating_from' => (float) $it['rating_from'],
            'name_ru' => $it['name_ru'], 'name_en' => $it['name_en'],
            'short_ru' => $it['short_ru'], 'short_en' => $it['short_en'],
            'color' => $it['color'], 'text_color' => $it['text_color'],
        ], LevelScaleService::resolve($ctx)['items']);

        return ['custom' => (bool) $scheme, 'levels' => $levels, 'scale' => $scale];
    }
}
