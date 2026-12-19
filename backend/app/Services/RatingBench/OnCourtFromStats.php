<?php

declare(strict_types=1);

namespace App\Services\RatingBench;

/**
 * Состав на площадке из статистики матча. Чистая функция, без БД.
 * null — как раньше (статистики нет или команда без запасных).
 */
final class OnCourtFromStats
{
    public const FIELDS = [
        'serves_total', 'aces', 'serve_errors',
        'attacks_total', 'kills', 'attack_errors',
        'blocks', 'block_errors',
        'digs', 'reception_errors',
        'assists',
    ];

    /**
     * @param int[] $rosterIds подтверждённая заявка
     * @param int[] $activeIds игроки заявки с хотя бы одним действием > 0
     * @return array<int,float>|null user_id => вес места; null — не применять
     */
    public static function weights(array $rosterIds, array $activeIds, int $format): ?array
    {
        $rosterIds = array_values(array_unique(array_map('intval', $rosterIds)));
        $n = count($rosterIds);
        if ($format <= 0 || $n <= $format) {
            return null;
        }
        $on = array_flip($rosterIds);
        $active = [];
        foreach ($activeIds as $id) {
            $id = (int) $id;
            if (isset($on[$id])) {
                $active[$id] = true;
            }
        }
        $k = count($active);
        if ($k === 0) {
            return null;
        }
        $w = [];
        if ($k === $format) {
            foreach (array_keys($active) as $u) {
                $w[$u] = 1.0;
            }
        } elseif ($k > $format) {
            $share = $format / $k;
            foreach (array_keys($active) as $u) {
                $w[$u] = $share;
            }
        } else {
            $rest = ($format - $k) / ($n - $k);
            foreach ($rosterIds as $u) {
                $w[$u] = isset($active[$u]) ? 1.0 : $rest;
            }
        }

        return $w;
    }
}
