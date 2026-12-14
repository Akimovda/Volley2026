<?php

namespace App\Support;

/**
 * Ссылки в тексте уведомлений: хранится простая разметка [текст](https://volleyplay.club/...) — один источник,
 * каждый канал рендерит сам (веб/Telegram/MAX — <a>, VK — «название + ссылка строкой», push и старые приложения — чистый текст).
 * Ссылками становятся только адреса нашего домена (volleyplay.club и поддомены); остальное выводится как текст.
 */
final class NotifLinks
{
    private const RE = '/\[([^\[\]\n]{1,300})\]\((https:\/\/[^\s()]+)\)/u';

    /** Собрать разметку ссылки; квадратные скобки в тексте заменяются круглыми, чтобы разметка не ломалась. */
    public static function link(string $text, string $url): string
    {
        $text = str_replace(['[', ']'], ['(', ')'], $text);

        return '[' . $text . '](' . $url . ')';
    }

    public static function isOurUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $host === 'volleyplay.club' || str_ends_with($host, '.volleyplay.club');
    }

    public static function has(?string $text): bool
    {
        return $text !== null && $text !== '' && preg_match(self::RE, $text) === 1;
    }

    /** Чистый текст без разметки (для push, старых приложений, любых каналов без ссылок). */
    public static function strip(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        return (string) preg_replace(self::RE, '$1', $text);
    }

    /** Ссылки нашего домена в порядке появления: [['text' => …, 'url' => …], …]. */
    public static function links(?string $text): array
    {
        if (!self::has($text)) {
            return [];
        }
        preg_match_all(self::RE, (string) $text, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            if (self::isOurUrl($x[2])) {
                $out[] = ['text' => $x[1], 'url' => $x[2]];
            }
        }

        return $out;
    }

    /** Путь + query для навигации внутри приложения/сайта (как action_url). */
    public static function toPath(string $url): string
    {
        $p = parse_url($url);
        $path = ($p['path'] ?? '') !== '' ? $p['path'] : '/';

        return $path . (!empty($p['query']) ? '?' . $p['query'] : '');
    }

    /** HTML для Telegram/MAX/веба ($bareUrlLabel — подпись для «голых» адресов, только веб): весь текст экранируется, ссылки нашего домена → <a href>, чужие — просто текст. */
    public static function toHtml(?string $text, ?string $bareUrlLabel = null, bool $boldLinks = false): string
    {
        $text = (string) $text;
        $parts = preg_split(self::RE, $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $html = '';
        // preg_split с захватом: [текст0, label1, url1, текст1, label2, url2, …]
        for ($i = 0, $n = count($parts); $i < $n; $i += 3) {
            $seg = htmlspecialchars($parts[$i], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            if ($bareUrlLabel !== null) {
                // «голые» адреса в обычном тексте (не внутри разметки) — ссылкой с подписью (веб-список уведомлений)
                $seg = (string) preg_replace('/(https?:\/\/[^\s<]+)/', '<a href="$1" rel="nofollow">' . htmlspecialchars($bareUrlLabel, ENT_NOQUOTES, 'UTF-8') . '</a>', $seg);
            }
            $html .= $seg;
            if (isset($parts[$i + 1])) {
                $label = htmlspecialchars($parts[$i + 1], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $url   = $parts[$i + 2];
                $a = '<a href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $label . '</a>';
                // $boldLinks (Telegram): жирным — синяя ссылка на тёмной теме плохо читается
                $html .= self::isOurUrl($url) ? ($boldLinks ? '<b>' . $a . '</b>' : $a) : $label;
            }
        }

        return $html;
    }

    /**
     * VK не умеет гиперссылки в тексте: название остаётся текстом, а под строкой с ним — короткая ссылка (VK делает её кликабельной).
     */
    public static function toVk(?string $text): string
    {
        $lines = explode("\n", (string) $text);
        $out   = [];
        foreach ($lines as $line) {
            $urls = array_column(self::links($line), 'url');
            $out[] = self::strip($line);
            foreach (array_unique($urls) as $u) {
                $out[] = '   ↳ ' . $u;
            }
        }

        return implode("\n", $out);
    }
}
