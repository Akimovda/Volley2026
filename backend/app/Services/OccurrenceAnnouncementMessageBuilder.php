<?php

namespace App\Services;

use App\Data\ChannelMessageData;
use App\Models\EventOccurrence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class OccurrenceAnnouncementMessageBuilder
{
    // Консервативный потолок длины анонса для VK/MAX (rich-сообщений с безлимитным
    // параграфом там нет — весь текст, включая длинное описание кемпа, идёт одним
    // куском в API площадки). Точные официальные лимиты не проверялись, значение
    // выбрано с запасом ниже типичных ограничений на пост/сообщение.
    private const CAMP_TEXT_LIMIT_VK_MAX = 4000;

    /** Лимиты длины анонса с запасом: подпись к фото в Telegram — 1024 символа, текстовое сообщение — 4096. */
    private const TELEGRAM_CAPTION_SAFE = 1000;
    private const TELEGRAM_TEXT_SAFE    = 4000;

    public function build(EventOccurrence $occurrence, array $options = []): ChannelMessageData
    {
        $event    = $occurrence->event;
        $tz       = $occurrence->timezone ?: ($event->timezone ?: 'UTC');
        $platform = (string) ($options['platform'] ?? '');
        $isCamp   = (string) ($event->format ?? '') === 'camp';

        $starts = Carbon::parse($occurrence->starts_at, 'UTC')->setTimezone($tz);

        // Время окончания
        $durationSec = $occurrence->duration_sec ?? $event->duration_sec ?? null;
        $ends = $durationSec ? $starts->copy()->addSeconds((int) $durationSec) : null;

        // Ссылка
        $link = !empty($options['private_link'])
            ? (string) $options['private_link']
            : route('events.show', ['event' => $event->id, 'occurrence' => $occurrence->id]);

        // Картинка(и)
        $imageUrl  = null;
        $imageUrls = [];
        if ((bool) ($options['include_image'] ?? true)) {
            // 1. Сначала ищем cover (загруженный файл напрямую на Event)
            $media = $event->media?->first();

            if ($media) {
                $imageUrl  = $media->getUrl();
                $imageUrls = [$imageUrl];
            } else {
                // 2. Потом ищем из галереи организатора (event_photos — JSON массив ID)
                $photoIds = $event->event_photos ?? [];
                if (is_string($photoIds)) {
                    $photoIds = json_decode($photoIds, true) ?: [];
                }

                if (!empty($photoIds)) {
                    // Коллаж — до 10 фото (технический потолок Telegram media-группы)
                    $galleryMediaItems = \Spatie\MediaLibrary\MediaCollections\Models\Media::query()
                        ->whereIn('id', array_slice($photoIds, 0, 10))
                        ->get()
                        ->keyBy('id');
                    foreach (array_slice($photoIds, 0, 10) as $pid) {
                        $m = $galleryMediaItems->get($pid);
                        if ($m) {
                            $imageUrls[] = $m->getUrl();
                        }
                    }
                    $imageUrl = $imageUrls[0] ?? null;
                }
            }

            // 3. Фолбэк — дефолтная картинка по направлению
            if (!$imageUrl) {
                $direction = (string) ($event->direction ?? 'classic');
                $appUrl    = rtrim((string) config('app.url'), '/');
                $imageUrl  = $direction === 'beach'
                    ? $appUrl . '/img/beach.webp'
                    : $appUrl . '/img/classic.webp';
                $imageUrls = [$imageUrl];
            }
        }
        // Для MAX конвертируем WebP → JPEG (rich message/коллаж — только Telegram, MAX не касается)
        if (!empty($imageUrl) && ($options['platform'] ?? '') === 'max') {
            $imageUrl = $this->convertWebpToJpegUrl($imageUrl) ?? null;
        }

        // Кемп — всегда одно фото, без коллажа. Коллаж переключает Telegram на rich-
        // сообщение, а его параграф не парсит HTML → жирный/курсив/подчёркивание из
        // описания кемпа отобразились бы как обычный текст (см. buildCampText()).
        if ($isCamp && count($imageUrls) > 1) {
            $imageUrls = array_slice($imageUrls, 0, 1);
        }

        // Список игроков/команд — строится один раз, используется и внутри общего $text
        // (VK/MAX/телеграм-фолбэк), и отдельно как listTitle/listText (телеграм details-блок)
        $listTitle = null;
        $listText  = null;
        $textShort = null;

        // Текст анонса — у кемпа принципиально другой макет (даты кемпа вместо
        // времени начала/окончания, без блока "Мест/Команд", без списка игроков,
        // с описанием мероприятия) — см. buildCampText().
        // лимит длины текста: подпись к фото Telegram — 1024, обычное сообщение — 4096, VK/MAX — ~4000 (нужен блоку «Описание»)
        $options['_text_limit'] = $platform === 'telegram'
            ? ($imageUrl ? self::TELEGRAM_CAPTION_SAFE : self::TELEGRAM_TEXT_SAFE)
            : self::CAMP_TEXT_LIMIT_VK_MAX;

        $text = $isCamp
            ? $this->buildCampText($occurrence, $starts, $ends, $platform, $textShort, $options)
            : $this->buildText($occurrence, $options, $starts, $ends, $tz, $platform, $listTitle, $listText, $textShort);

        $finalized = (bool) ($options['finalized'] ?? false);

        return new ChannelMessageData(
            title:      (string) $event->title,
            text:       $text,
            buttonUrl:  $link,
            buttonText: $finalized
                ? __('events.channel_announcement_finalized_button', [], 'ru')
                : 'Записаться!',
            imageUrl:   $imageUrl,
            silent:     (bool) ($options['silent'] ?? false),
            messageThreadId: $options['message_thread_id'] ?? null,
            imageUrls:  $imageUrls,
            listTitle:  $listTitle,
            listText:   $listText,
            textShort:  $textShort,
        );
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Макет анонса для мероприятий формата "camp" (кемп): фото → название → даты
     * кемпа → адрес → организатор → формат игры → уровень → цена → описание →
     * кнопка записи. Без блока "Мест/Команд" и без списка записавшихся — описание
     * кемпа может быть длинным и не должно конкурировать за лимит длины сообщения.
     */
    private function buildCampText(
        EventOccurrence $occurrence,
        Carbon $starts,
        ?Carbon $ends,
        string $platform,
        ?string &$textShort = null,
        array $options = []
    ): string {
        $event     = $occurrence->event;
        $location  = $event->location;
        $organizer = $event->organizer;

        $lines = [];

        // ── Название ──────────────────────────────────────────────────────────
        $lines[] = $this->bold($platform, (string) $event->title);
        $lines[] = '';

        // ── Даты кемпа ────────────────────────────────────────────────────────
        $lines[] = '🗓 ' . $this->formatCampDateRange($starts, $ends);

        // ── Адрес ─────────────────────────────────────────────────────────────
        if ($location) {
            $addrParts = array_filter([
                $location->metro ?? null,
                $location->city?->name ?? null,
                $location->address ?? null,
            ]);
            $addr = $addrParts ? implode(', ', $addrParts) : ($location->name ?? null);
            if ($addr) {
                $lines[] = "📍 {$addr}";
            }
        }

        // ── Организатор ───────────────────────────────────────────────────────
        if ($organizer) {
            $orgName = trim((string) ($organizer->name ?? ''));
            if ($orgName !== '') {
                $lines[] = "👤 Организатор: {$orgName}";
            }
        }

        $lines[] = '';

        // ── Формат ────────────────────────────────────────────────────────────
        $gameSettings = $this->loadGameSettings((int) $event->id);
        $subtype      = (string) ($gameSettings['subtype'] ?? '');
        $direction    = (string) ($event->direction ?? 'classic');

        $formatLabel = $this->formatLabel($direction, $subtype);
        if ($formatLabel !== '') {
            $lines[] = "🏐 Формат: {$formatLabel}";
        }

        // ── Уровень ───────────────────────────────────────────────────────────
        $levelLine = $this->buildLevelLine($event, $direction);
        if ($levelLine !== '') {
            $lines[] = "📈 Уровень: {$levelLine}";
            $lines[] = '⭐ Рейтинг: ' . $this->ratingRangeText($event, $direction);
        }

        // ── Цена ──────────────────────────────────────────────────────────────
        if ($event->price_minor > 0) {
            $amount   = number_format($event->price_minor / 100, 2, ',', ' ');
            $currency = $this->currencySymbol((string) ($event->price_currency ?? 'RUB'));
            $lines[] = "💸 {$amount} {$currency}";
        } elseif (!empty($event->price_text)) {
            $lines[] = "💸 {$event->price_text}";
        } else {
            $lines[] = '💸 ' . __('events.channel_announcement_price_free', [], 'ru');
        }

        // ── Описание ──────────────────────────────────────────────────────────
        // Telegram отправляется classic-сообщением (parse_mode=HTML) — сохраняем
        // жирный/курсив/подчёркнутый/зачёркнутый текст и ссылки из Trix-описания.
        // VK/MAX HTML не поддерживают вообще — только чистый текст.
        // Чекбокс «Описание» в настройках каналов (по умолчанию для кемпа — включено, как было всегда)
        $rawDescription = ($options['include_description'] ?? true) ? (string) ($event->description_html ?? '') : '';
        $description = $platform === 'telegram'
            ? $this->htmlToTelegramSafe($rawDescription)
            : $this->htmlToPlainText($rawDescription);
        if ($description !== '') {
            $lines[] = '';
            $lines[] = $description;
        }

        $text = implode("\n", $lines);

        // VK/MAX не поддерживают rich-сообщения с безлимитным параграфом — обрезаем
        // весь текст целиком консервативным лимитом, чтобы не упереться в лимит API.
        if (in_array($platform, ['vk', 'max'], true) && mb_strlen($text) > self::CAMP_TEXT_LIMIT_VK_MAX) {
            $text = mb_substr($text, 0, self::CAMP_TEXT_LIMIT_VK_MAX - 1) . '…';
        }

        $textShort = $text;

        return $text;
    }

    /**
     * Диапазон дат кемпа: «8 сентября» (один день), «8-10 сентября» (в пределах
     * одного месяца), «28 августа – 2 сентября» (на стыке месяцев/лет).
     */
    private function formatCampDateRange(Carbon $starts, ?Carbon $ends): string
    {
        $startsRu = $starts->locale('ru');

        if (!$ends || $ends->isSameDay($starts)) {
            return $startsRu->translatedFormat('j F');
        }

        $endsRu = $ends->locale('ru');

        if ($starts->year !== $ends->year) {
            return $startsRu->translatedFormat('j F Y') . ' – ' . $endsRu->translatedFormat('j F Y');
        }

        if ($starts->month === $ends->month) {
            return $starts->day . '-' . $endsRu->translatedFormat('j F');
        }

        return $startsRu->translatedFormat('j F') . ' – ' . $endsRu->translatedFormat('j F');
    }

    /** Добавляет комбинирующий символ (зачёркивание/подчёркивание) после каждого не пробельного символа; & < > экранируются, чтобы strip_tags/decode ниже их не тронули. */
    private function combineMark(string $text, string $mark): string
    {
        $out = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $out .= $ch . (preg_match('/\s/u', $ch) ? '' : $mark);
        }

        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $out);
    }

    /**
     * HTML описания (Trix) → чистый текст с сохранением переносов строк:
     * <br> и закрывающие блочные теги → \n, <li> → "- ", остальные теги вырезаются.
     */
    private function htmlToPlainText(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // VK/MAX в обычном тексте разметки не имеют — зачёркивание и подчёркивание передаём символами Юникода
        // (комбинирующая черта U+0336 / U+0332 после каждой буквы): видны везде, без зависимости от API площадки.
        $html = preg_replace_callback('/<(del|s|strike)\b[^>]*>(.*?)<\/\1>/is', function ($m) {
            return $this->combineMark(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5), "\u{0336}");
        }, $html);
        $html = preg_replace_callback('/<(u|ins)\b[^>]*>(.*?)<\/\1>/is', function ($m) {
            return $this->combineMark(html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5), "\u{0332}");
        }, $html);

        $text = preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = preg_replace('/<\/(p|li|div|h[1-6])>/i', "\n", $text);
        $text = preg_replace('/<li[^>]*>/i', '- ', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        $lines = array_map('rtrim', explode("\n", $text));

        return trim(implode("\n", $lines));
    }

    /**
     * Inline-теги Trix-описания, которые Telegram parse_mode=HTML понимает нативно.
     * Ключ — тег из Trix/Purifier-разметки, значение — safe-тег для вывода в Telegram.
     */
    private const TELEGRAM_SAFE_INLINE_TAGS = [
        'b' => 'b', 'strong' => 'b',
        'i' => 'i', 'em' => 'i',
        'u' => 'u',
        's' => 's', 'strike' => 's', 'del' => 's',
    ];

    /** Блочные теги Trix-разметки — переносятся строкой, собственной разметки не имеют. */
    private const TELEGRAM_BLOCK_TAGS = ['p', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'tr', 'figure', 'figcaption'];

    /**
     * Целевая длина ГОТОВОГО HTML описания кемпа для Telegram (с тегами разметки) —
     * запас под остальные строки анонса (дата/адрес/организатор/формат/уровень/цена),
     * чтобы classic caption (лимит 1024 символа) не обрезался Telegram'ом посередине тега.
     */
    private const TELEGRAM_DESCRIPTION_HTML_BUDGET = 600;

    /**
     * HTML описания (Trix) → Telegram-safe HTML: жирный/курсив/подчёркивание/зачёркивание/
     * ссылки сохраняются как реальные теги (parse_mode=HTML), остальная разметка (заголовки,
     * списки, таблицы, картинки) сводится к переносам строк и "- " для пунктов списка.
     * Обрезка текста — на уровне DOM (бюджет символов), а не сырой HTML-строки, поэтому
     * теги всегда остаются закрытыми и Telegram не падает с ошибкой парсинга.
     */
    private function htmlToTelegramSafe(string $html, ?int $htmlBudget = null): string
    {
        $htmlBudget = $htmlBudget ?? self::TELEGRAM_DESCRIPTION_HTML_BUDGET;
        if (trim($html) === '') {
            return '';
        }

        libxml_use_internal_errors(true);
        $dom = new \DOMDocument();
        $loaded = $dom->loadHTML(
            '<?xml encoding="utf-8"?><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();

        $root = $loaded ? $dom->getElementsByTagName('div')->item(0) : null;
        if (!$root) {
            return htmlspecialchars($this->htmlToPlainText($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        // Бюджет считает видимые символы, а не байты разметки — теги (<b>, <a href="...">
        // и т.п.) добавляют сверху. Поэтому целимся итеративно: если готовый HTML всё ещё
        // длиннее целевого лимита, уменьшаем текстовый бюджет и рендерим заново (DOM не
        // меняется, только счётчик, поэтому пересчёт дёшев и детерминирован).
        $textBudget = $htmlBudget;
        $text = '';
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $consumed = $textBudget;
            $text = $this->renderTelegramSafeNode($root, $consumed);
            $overshoot = mb_strlen($text) - $htmlBudget;
            if ($overshoot <= 0 || $textBudget <= 0) {
                break;
            }
            $textBudget = max(0, $textBudget - $overshoot - 5);
        }

        $text  = preg_replace('/\n{3,}/', "\n\n", $text);
        $lines = array_map('rtrim', explode("\n", $text));

        return trim(implode("\n", $lines));
    }

    private function renderTelegramSafeNode(\DOMNode $node, int &$budget): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($budget <= 0) {
                break;
            }

            if ($child->nodeType === XML_TEXT_NODE) {
                $textContent = $child->textContent;
                if (mb_strlen($textContent) > $budget) {
                    $textContent = mb_substr($textContent, 0, $budget) . '…';
                    $budget = 0;
                } else {
                    $budget -= mb_strlen($textContent);
                }
                $out .= htmlspecialchars($textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if ($tag === 'br') {
                $out .= "\n";
                continue;
            }
            if ($tag === 'img') {
                continue;
            }

            $inner = $this->renderTelegramSafeNode($child, $budget);

            if (isset(self::TELEGRAM_SAFE_INLINE_TAGS[$tag])) {
                $safeTag = self::TELEGRAM_SAFE_INLINE_TAGS[$tag];
                $out .= "<{$safeTag}>{$inner}</{$safeTag}>";
                continue;
            }

            if ($tag === 'a' && $child instanceof \DOMElement) {
                $href = $child->getAttribute('href');
                $out .= $href !== ''
                    ? '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">' . $inner . '</a>'
                    : $inner;
                continue;
            }

            if ($tag === 'li') {
                $out .= '- ' . $inner . "\n";
                continue;
            }

            if (in_array($tag, self::TELEGRAM_BLOCK_TAGS, true)) {
                $out .= $inner . "\n";
                continue;
            }

            // span/mark/sub/sup/ul/ol/table/thead/tbody/td/th и т.п. — прозрачные
            // обёртки, разворачиваем содержимое без собственной разметки
            $out .= $inner;
        }

        return $out;
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function buildText(
        EventOccurrence $occurrence,
        array $options,
        Carbon $starts,
        ?Carbon $ends,
        string $tz,
        string $platform,
        ?string &$listTitle = null,
        ?string &$listText = null,
        ?string &$textShort = null
    ): string {
        $event     = $occurrence->event;
        $location  = $event->location;
        $organizer = $event->organizer;

        $lines = [];

        // ── Название ──────────────────────────────────────────────────────────
        $lines[] = $this->bold($platform, (string) $event->title);
        $lines[] = '';

        // ── Дата ─────────────────────────────────────────────────────────────
        $dateStr = $starts->locale('ru')->translatedFormat('j F, l'); // «7 мая, четверг»
        $lines[] = "🗓 {$dateStr}";

        // ── Время ─────────────────────────────────────────────────────────────
        $timeStr = $starts->format('H:i');
        if ($ends) {
            $timeStr .= '–' . $ends->format('H:i');
        }
        $tzLabel    = $this->formatTimezone($tz);
        $durationStr = $ends ? $this->formatDuration($starts, $ends) : '';
        $timeLine = "⏰ {$timeStr} ({$tzLabel})";
        if ($durationStr) {
            $timeLine .= " ⏳ {$durationStr}";
        }
        $lines[] = $timeLine;

        // ── Адрес ─────────────────────────────────────────────────────────────
        if ($location) {
            $addrParts = array_filter([
                $location->metro ?? null,
                $location->city?->name ?? null,
                $location->address ?? null,
            ]);
            $addr = $addrParts ? implode(', ', $addrParts) : ($location->name ?? null);
            if ($addr) {
                $lines[] = "📍 {$addr}";
            }
        }

        // ── Организатор ───────────────────────────────────────────────────────
        if ($organizer) {
            $orgName = trim((string) ($organizer->name ?? ''));
            if ($orgName !== '') {
                $lines[] = "👤 Организатор: {$orgName}";
            }
        }

        $lines[] = '';

        // ── Турнир / лига ─────────────────────────────────────────────────────
        if ((string) ($event->format ?? '') === 'tournament') {
            $leagueName = null;
            if (!empty($event->season_id)) {
                $season = $event->relationLoaded('season') ? $event->season : $event->season()->with('league')->first();
                $leagueName = $season?->league?->name;
            }
            $lines[] = $leagueName ? "🏆 Турнир {$leagueName}" : '🏆 Турнир';
        }

        // ── Формат ────────────────────────────────────────────────────────────
        $gameSettings = $this->loadGameSettings((int) $event->id);
        $subtype      = (string) ($gameSettings['subtype'] ?? '');
        $direction    = (string) ($event->direction ?? 'classic');

        $formatLabel = $this->formatLabel($direction, $subtype);
        if ($formatLabel !== '') {
            $lines[] = "🏐 Формат: {$formatLabel}";
        }

        // ── Уровень ───────────────────────────────────────────────────────────
        $levelLine = $this->buildLevelLine($event, $direction);
        if ($levelLine !== '') {
            $lines[] = "📈 Уровень: {$levelLine}";
            $lines[] = '⭐ Рейтинг: ' . $this->ratingRangeText($event, $direction);
        }

        // ── Цена ──────────────────────────────────────────────────────────────
        if ($event->price_minor > 0) {
            $amount   = number_format($event->price_minor / 100, 2, ',', ' ');
            $currency = $this->currencySymbol((string) ($event->price_currency ?? 'RUB'));
            $lines[] = "💸 {$amount} {$currency}";
        } elseif (!empty($event->price_text)) {
            $lines[] = "💸 {$event->price_text}";
        } else {
            $lines[] = '💸 ' . __('events.channel_announcement_price_free', [], 'ru');
        }

        $lines[] = '';

        // ── Мест / Команд ────────────────────────────────────────────────────
        $finalized            = (bool) ($options['finalized'] ?? false);
        $isTournament         = (string) ($event->format ?? '') === 'tournament';
        $isIndividualTournament = $isTournament
            && (string) ($event->registration_mode ?? '') === 'tournament_individual';

        $reserveTeamIds       = [];
        $reserveTeamPositions = [];
        if ($isTournament && !$isIndividualTournament) {
            $teamsMax        = (int) ($event->tournament_teams_count ?? 0);
            $reserveData     = $this->getReserveTeamData(
                (int) $occurrence->id,
                (int) $event->id,
                $event->season_id ? (int) $event->season_id : null
            );
            $reserveTeamIds       = $reserveData['ids'];
            $reserveTeamPositions = $reserveData['positions'];
            $teamsRegistered = $this->countRegisteredTeams((int) $occurrence->id, $reserveTeamIds);
            $teamsReserveCount = empty($reserveTeamIds) ? 0 : (int) DB::table('event_teams')
                ->where('occurrence_id', $occurrence->id)
                ->whereIn('id', $reserveTeamIds)
                ->where('status', '!=', 'rejected')
                ->count();
            if ($finalized) {
                $lines[] = __('events.channel_announcement_finalized_line', [], 'ru');
            } elseif ($teamsMax > 0) {
                $header = "👥 Команд: {$teamsRegistered} / {$teamsMax}";
                if ($teamsReserveCount > 0) {
                    $header .= " · {$teamsReserveCount} в резерве";
                }
                $lines[] = $header;
            }
        } else {
            // Ёмкость даты (авто увеличение кворума): «из M» по числу команд даты
            $maxPlayers  = app(OccurrenceLimitService::class)->maxPlayers($occurrence);
            $reserveMax  = (int) ($gameSettings['reserve_players_max'] ?? 0);
            $totalMax    = $maxPlayers + $reserveMax;
            $registered  = $this->countRegistered((int) $occurrence->id);
            $free        = $totalMax > 0 ? max(0, $totalMax - $registered) : null;

            if ($finalized) {
                $lines[] = __('events.channel_announcement_finalized_line', [], 'ru');
            } elseif ($totalMax > 0) {
                $freeLabel = $free === 0
                    ? "Мест нет 🔴"
                    : ($free <= 3 ? "Осталось мест: {$free} из {$totalMax} 🟡" : "Осталось мест: {$free} из {$totalMax}!");
                $lines[] = "🧑‍🧑‍🧒 {$freeLabel}";
            }

            // Средний уровень записавшихся — пересчитывается при каждом обновлении анонса вместе со списком игроков
            if (!$finalized) {
                $avgRating = app(\App\Services\PlayerQualityService::class)->forOccurrence($occurrence);
                if ($avgRating !== null) {
                    $lines[] = '📊 Средний рейтинг: ' . number_format($avgRating, 2, '.', '');
                }
            }
        }

        // Снимок текста ДО списка — для rich-параграфа Telegram (список рендерится
        // отдельно в details-блоке, не должен дублироваться внутри параграфа)
        $textShort = implode("\n", $lines);

        // ── Список игроков / команд ───────────────────────────────────────────
        // ВАЖНО: listTitle/listText ниже выставляются ВСЕГДА, когда includeList=true —
        // даже при нулевом составе (плейсхолдер "Пока никто не записался/не сформирована").
        // Раньше list-переменные оставались null, пока никто не зарегистрирован → у Telegram
        // TelegramChannelPublisher::isRichEligible() переключался kind text/photo↔rich при
        // КАЖДОМ переходе через 0 регистраций (кто-то вышел — kind назад, кто-то зашёл —
        // kind вперёд) → update() делал delete+resend вместо редактирования на каждый такой
        // переход (баг найден 2026-09-09 по скачущему external_message_id в channel_publish_logs
        // на бою). kind должен быть стабилен на весь срок жизни анонса — не зависеть от того,
        // пуст список прямо сейчас или нет.
        $includeList = (bool) ($options['include_registered_list'] ?? true);
        if ($includeList) {
            if ($isTournament && !$isIndividualTournament) {
                [$mainList, $reserveList] = $this->buildTeamList((int) $occurrence->id, $direction, $reserveTeamIds, $reserveTeamPositions);
                $mainListOrPlaceholder = $mainList !== '' ? $mainList : __('events.channel_announcement_no_teams', [], 'ru');

                $lines[] = '';
                $lines[] = $this->bold($platform, 'Список команд:');
                $lines[] = $mainListOrPlaceholder;

                $listTitle = 'Список команд';
                $listText  = $mainListOrPlaceholder;

                if ($reserveList !== '') {
                    $lines[] = '';
                    $lines[] = $this->bold($platform, '⏳ Лист ожидания:');
                    $lines[] = $reserveList;

                    $listText .= "\n\n⏳ Лист ожидания:\n" . $reserveList;
                }
            } else {
                $regCount = isset($registered) ? $registered : $this->countRegistered((int) $occurrence->id);
                $playerList = $regCount > 0 ? $this->buildPlayerList((int) $occurrence->id) : '';
                $playerListOrPlaceholder = $playerList !== '' ? $playerList : __('events.channel_announcement_no_players', [], 'ru');

                $lines[] = '';
                $lines[] = $this->bold($platform, 'Список игроков:');
                $lines[] = $playerListOrPlaceholder;

                $listTitle = 'Список игроков';
                $listText  = $playerListOrPlaceholder;
            }
        }

        $full = implode("\n", $lines);

        // ── Описание (чекбокс «Описание» у кемпов, мастер-классов, турниров) ────
        // Блок идёт сразу после названия. Бюджет длины считаем ПО ИТОГУ — после списка игроков: описание сокращается
        // («…» в конце), а если места почти нет — не выводится вовсе, но дата/адрес/список игроков не режутся.
        if (!empty($options['include_description'])) {
            $head = $lines[0] . "\n\n";
            $block = $this->descriptionBlock($event, $options, $platform, mb_strlen($full));
            if ($block !== '' && str_starts_with($full, $head)) {
                $full      = $head . $block . "\n\n" . substr($full, strlen($head));
                $textShort = ($textShort !== null && str_starts_with($textShort, $head))
                    ? $head . $block . "\n\n" . substr($textShort, strlen($head))
                    : $textShort;
            }
        }

        return $full;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Блок «📃 Описание:» для анонса, не длиннее свободного места (лимит сообщения минус остальной текст).
     * Telegram — с жирным/курсивом/ссылками (HTML), VK/MAX — чистый текст. Обрезка — по словам/DOM, с «…» в конце.
     * Свободного места меньше минимума — пустая строка (описание не показываем, чтобы не резать список игроков).
     */
    private function descriptionBlock(object $event, array $options, string $platform, int $baseLen): string
    {
        $raw = trim((string) ($event->description_html ?? ''));
        if ($raw === '') {
            return '';
        }

        $limit    = (int) ($options['_text_limit'] ?? self::TELEGRAM_CAPTION_SAFE);
        $header   = $this->bold($platform, '📃 Описание:');
        $overhead = mb_strlen($header) + 1 /* перенос после заголовка */ + 2 /* пустая строка после блока */;
        $budget   = $limit - $baseLen - $overhead;
        if ($budget < 60) {
            return '';
        }

        if ($platform === 'telegram') {
            $body = $this->htmlToTelegramSafe($raw, $budget);
            if (mb_strlen($body) > $budget) { // разметка не уложилась — безопасный запасной вариант: чистый текст
                $body = htmlspecialchars($this->truncateAtWord($this->htmlToPlainText($raw), $budget), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        } else {
            $body = $this->truncateAtWord($this->htmlToPlainText($raw), $budget);
        }

        $body = trim($body);

        return $body === '' ? '' : $header . "\n" . $body;
    }

    /** Обрезка по границе слова до $max символов с «…» в конце (если обрезали). */
    private function truncateAtWord(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, max(1, $max - 1));
        $pos = max(mb_strrpos($cut, ' ') ?: 0, mb_strrpos($cut, "\n") ?: 0);
        if ($pos > $max * 0.6) {
            $cut = mb_substr($cut, 0, $pos);
        }

        return rtrim($cut, " \t\n.,;:—-") . '…';
    }

    private function bold(string $platform, string $text): string
    {
        if ($platform === 'telegram') {
            return "<b>{$text}</b>";
        }
        return $text;
    }
    /**
     * Конвертирует WebP URL → JPEG для платформ которые не поддерживают WebP (MAX).
     * Скачивает файл, конвертирует через GD и сохраняет во временный публичный файл.
     */
    private function convertWebpToJpegUrl(string $url): ?string
    {
        if (!str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?? ''), '.webp')) {
            return $url;
        }
    
        try {
            $cacheDir = public_path('img/converted/');
            if (!is_dir($cacheDir)) {
                mkdir($cacheDir, 0755, true);
            }
    
            $cacheFile = $cacheDir . md5($url) . '.jpg';
            $cacheUrl  = rtrim(config('app.url'), '/') . '/img/converted/' . md5($url) . '.jpg';
    
            // Уже конвертировали — отдаём кэш
            if (file_exists($cacheFile)) {
                return $cacheUrl;
            }
    
            // Если это локальный файл — читаем напрямую, иначе скачиваем
            $localPath = public_path(parse_url($url, PHP_URL_PATH));
            if (file_exists($localPath)) {
                $img = imagecreatefromwebp($localPath);
            } else {
                $content = file_get_contents($url);
                if (!$content) return null;
                $tmpIn = tempnam(sys_get_temp_dir(), 'webp_') . '.webp';
                file_put_contents($tmpIn, $content);
                $img = imagecreatefromwebp($tmpIn);
                unlink($tmpIn);
            }
    
            if (!$img) return null;
            imagejpeg($img, $cacheFile, 90);
            imagedestroy($img);
    
            return $cacheUrl;
        } catch (\Throwable $e) {
            \Log::warning('WebP→JPEG failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Метка формата: «4-2», «2×2», «Тренировка» и т.д.
     */
    private function formatLabel(string $direction, string $subtype): string
    {
        $subtypeMap = [
            '4x4'        => '4×4',
            '4x2'        => '4-2',
            '5x1'        => '5-1',
            '5x1_libero' => '5-1 с либеро',
            '2x2'        => '2×2',
            '3x3'        => '3×3',
        ];

        if ($subtype !== '' && isset($subtypeMap[$subtype])) {
            return $subtypeMap[$subtype];
        }

        return match ($direction) {
            'beach'   => 'Пляжный волейбол',
            'classic' => 'Классический волейбол',
            default   => '',
        };
    }

    /**
     * Строка уровня: «🟠 Ср- — 🟣 Ср+». Сокращения и терминология (в т.ч.
     * питерская Lite/Medium/Hard для событий в СПб/ЛО) — те же, что и на сайте
     * (level_name_short() + level_terminology_scope_for_event()).
     */
    private function buildLevelLine(object $event, string $direction): string
    {
        $d = $direction === 'beach' ? 'beach' : 'classic';
        $min = $event->{$d . '_rating_min'} ?? null;
        $max = $event->{$d . '_rating_max'} ?? null;

        // «🟠 Ср- — 🟣 Ср+»: сокращённые названия по шкале контекста (СПб/ЛО — Lite/Medium/Hard и т.д.) и цветной кружок у КАЖДОГО конца;
        // один уровень на оба конца — один кружок с названием. Диапазон числами — отдельной строкой «Рейтинг».
        $scope = level_terminology_scope_for_event($event);
        $scale = \App\Services\LevelScaleService::resolve(['scope' => $scope, 'organizer_id' => (int) ($event->organizer_id ?? 0) ?: null]);
        $en    = app()->getLocale() === 'en';
        $norm  = fn ($v) => ($v === null || $v === '') ? null : number_format((float) $v, 2, '.', '');
        $lo = $norm($min) ?? '1.00';
        $hi = $norm($max) ?? '7.00';

        $part = function (string $r) use ($scale, $en): array {
            $it    = \App\Services\LevelScaleService::itemForRating($scale, $r);
            $short = (string) (($en ? ($it['short_en'] ?? null) : null) ?: ($it['short_ru'] ?? null) ?: ($it['name_ru'] ?? ''));

            return [
                trim($this->levelEmoji(\App\Services\LevelScaleService::platformLevelForRating($r)) . ' ' . $short),
                (string) ($it['rating_from'] ?? $r),
            ];
        };
        [$a, $aKey] = $part($lo);
        [$b, $bKey] = $part($hi);

        return $aKey === $bKey ? $a : $a . ' — ' . $b;
    }

    private function ratingRangeText(object $event, string $direction): string
    {
        $d = $direction === 'beach' ? 'beach' : 'classic';

        return rating_range_text($event->{$d . '_rating_min'} ?? null, $event->{$d . '_rating_max'} ?? null);
    }

    private function levelEmoji(int $level): string
    {
        return match ($level) {
            1 => '⚪️',
            2 => '🟡',
            3 => '🟠',
            4 => '🔵',
            5 => '🟣',
            6 => '🟤',
            7 => '🔴',
            8 => '⚫',
            default => '',
        };
    }

    /**
     * Форматирует timezone: «Europe/Moscow» → «MSK (UTC+03:00)»
     */
    private function formatTimezone(string $tz): string
    {
        try {
            $dt     = new \DateTime('now', new \DateTimeZone($tz));
            $offset = $dt->getOffset();
            $sign   = $offset >= 0 ? '+' : '-';
            $h      = abs((int) floor($offset / 3600));
            $m      = abs((int) (($offset % 3600) / 60));
            $utc    = sprintf('UTC%s%02d:%02d', $sign, $h, $m);

            // Попытка дать короткий псевдоним
            $abbr = $dt->format('T');
            if (preg_match('/^[A-Z]{2,5}$/', $abbr)) {
                return "{$abbr} {$utc}";
            }

            return $utc;
        } catch (\Throwable) {
            return $tz;
        }
    }

    /**
     * Длительность: «2 ч», «1 ч 30 мин», «45 мин»
     */
    private function formatDuration(Carbon $starts, Carbon $ends): string
    {
        $mins = (int) $starts->diffInMinutes($ends);
        if ($mins <= 0) return '';
        $h = intdiv($mins, 60);
        $m = $mins % 60;

        if ($h === 0) return "{$m} мин";
        if ($m === 0) return "{$h} ч";
        return "{$h} ч {$m} мин";
    }

    private function currencySymbol(string $code): string
    {
        return match ($code) {
            'RUB' => '₽',
            'USD' => '$',
            'EUR' => '€',
            'KZT' => '₸',
            default => $code,
        };
    }

    private function countRegistered(int $occurrenceId): int
    {
        return (int) DB::table('event_registrations')
            ->where('occurrence_id', $occurrenceId)
            ->whereNull('cancelled_at')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', 'confirmed');
            })
            ->count();
    }

    /**
     * Список игроков с позициями.
     * Боты (is_bot = true) не показываются в публичном списке.
     */
    private function buildPlayerList(int $occurrenceId): string
    {
        $posLabels = [
            'setter'   => 'связующий',
            'outside'  => 'доигровщик',
            'opposite' => 'диагональный',
            'middle'   => 'центральный',
            'libero'   => 'либеро',
            'blocker'  => 'блокирующий',
            'defender' => 'защитник',
        ];

        $rows = DB::table('event_registrations as er')
            ->join('users as u', 'u.id', '=', 'er.user_id')
            ->where('er.occurrence_id', $occurrenceId)
            ->whereNull('er.cancelled_at')
            ->where(function ($q) {
                $q->whereNull('er.status')->orWhere('er.status', 'confirmed');
            })
            ->orderBy('er.id')
            ->limit(100)
            ->get(['u.name', 'u.first_name', 'u.last_name', 'er.position']);

        if ($rows->isEmpty()) {
            return '';
        }

        $lines = [];
        foreach ($rows as $i => $r) {
            $firstName = trim((string) ($r->first_name ?? ''));
            $lastName  = trim((string) ($r->last_name ?? ''));
            $fullName  = trim($lastName . ' ' . $firstName);
            $name      = $fullName !== '' ? $fullName : trim((string) ($r->name ?? 'Игрок'));

            $pos      = (string) ($r->position ?? '');
            // 'player' (пляжка / классика без амплуа) — единая роль, подпись «player» в списке не нужна
            $posLabel = $posLabels[$pos] ?? (($pos !== '' && $pos !== 'player') ? $pos : null);

            $line = ($i + 1) . '. ' . $name;
            if ($posLabel !== null) {
                $line .= ' - ' . $posLabel;
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    private function countRegisteredTeams(int $occurrenceId, array $excludeIds = []): int
    {
        $q = DB::table('event_teams')
            ->where('occurrence_id', $occurrenceId)
            ->where('status', '!=', 'rejected');
        if (!empty($excludeIds)) {
            $q->whereNotIn('id', $excludeIds);
        }
        return (int) $q->count();
    }

    /**
     * Возвращает ['ids' => int[], 'positions' => [team_id => reserve_position]].
     */
    private function getReserveTeamData(int $occurrenceId, int $eventId, ?int $seasonId): array
    {
        if ($seasonId) {
            $seasonEvt = DB::table('tournament_season_events')
                ->where('occurrence_id', $occurrenceId)
                ->first(['league_id']);
            if (!$seasonEvt) {
                return ['ids' => [], 'positions' => []];
            }
            $rows = DB::table('tournament_league_teams')
                ->where('league_id', $seasonEvt->league_id)
                ->where('status', 'reserve')
                ->whereNotNull('team_id')
                ->orderBy('reserve_position')
                ->get(['team_id', 'reserve_position']);
            $ids       = $rows->pluck('team_id')->map(fn($id) => (int) $id)->toArray();
            $positions = $rows->pluck('reserve_position', 'team_id')
                ->mapWithKeys(fn($pos, $id) => [(int) $id => (int) $pos])
                ->toArray();
            return ['ids' => $ids, 'positions' => $positions];
        }
        $rows = DB::table('event_teams')
            ->where('event_id', $eventId)
            ->where('occurrence_id', $occurrenceId)
            ->whereNotNull('reserve_position')
            ->orderBy('reserve_position')
            ->get(['id', 'reserve_position']);
        $ids       = $rows->pluck('id')->map(fn($id) => (int) $id)->toArray();
        $positions = $rows->pluck('reserve_position', 'id')
            ->mapWithKeys(fn($pos, $id) => [(int) $id => (int) $pos])
            ->toArray();
        return ['ids' => $ids, 'positions' => $positions];
    }

    /**
     * Список команд с игроками для командных турниров.
     * Возвращает [mainList, reserveList] — строки для основного состава и листа ожидания.
     */
    private function buildTeamList(int $occurrenceId, string $direction, array $reserveTeamIds = [], array $reservePositions = []): array
    {
        $posLabels = [
            'setter'   => 'связующий',
            'outside'  => 'доигровщик',
            'opposite' => 'диагональный',
            'middle'   => 'центральный',
            'libero'   => 'либеро',
            'blocker'  => 'блокирующий',
            'defender' => 'защитник',
            'reserve'  => 'запасной',
        ];

        $teams = DB::table('event_teams')
            ->where('occurrence_id', $occurrenceId)
            ->where('status', '!=', 'rejected')
            ->orderBy('id')
            ->limit(100)
            ->get(['id', 'name', 'reserve_position']);

        if ($teams->isEmpty()) {
            return ['', ''];
        }

        $mainTeams    = $teams->filter(fn($t) => !in_array((int) $t->id, $reserveTeamIds, true))->values();
        $reserveTeams = $teams->filter(fn($t) => in_array((int) $t->id, $reserveTeamIds, true))
            ->sortBy(fn($t) => $reservePositions[(int) $t->id] ?? ($t->reserve_position ?? 999))
            ->values();

        $buildLines = function ($teamGroup) use ($direction, $posLabels): array {
            $lines = [];
            foreach ($teamGroup as $i => $team) {
                $teamId   = (int) $team->id;
                $teamName = trim((string) ($team->name ?? '')) ?: 'Команда';
                $lines[]  = ($i + 1) . '. ' . $teamName;

                $members = DB::table('event_team_members as etm')
                    ->join('users as u', 'u.id', '=', 'etm.user_id')
                    ->where('etm.event_team_id', $teamId)
                    ->whereIn('etm.confirmation_status', ['confirmed', 'joined'])
                    ->orderBy('etm.position_order')
                    ->get(['u.first_name', 'u.last_name', 'u.name', 'etm.position_code']);

                foreach ($members as $member) {
                    $firstName = trim((string) ($member->first_name ?? ''));
                    $lastName  = trim((string) ($member->last_name ?? ''));
                    $fullName  = trim($lastName . ' ' . $firstName);
                    $name      = $fullName !== '' ? $fullName : trim((string) ($member->name ?? 'Игрок'));

                    $posCode  = (string) ($member->position_code ?? '');
                    $posLabel = $posLabels[$posCode] ?? null;
                    $line     = "    {$name}";
                    if ($direction !== 'beach' && $posLabel !== null) {
                        $line .= ' - ' . $posLabel;
                    }
                    $lines[] = $line;
                }
            }
            return $lines;
        };

        return [
            implode("\n", $buildLines($mainTeams)),
            implode("\n", $buildLines($reserveTeams)),
        ];
    }

    private function loadGameSettings(int $eventId): array
    {
        $row = DB::table('event_game_settings')
            ->where('event_id', $eventId)
            ->first(['subtype', 'min_players', 'max_players', 'reserve_players_max', 'gender_policy', 'libero_mode']);

        return $row ? (array) $row : [];
    }
}