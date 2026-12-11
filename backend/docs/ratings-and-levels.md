# Рейтинг игрока и шкалы уровней (этапы 1–3)

Итог на 2026-12-11. Все три этапа на проде (`main` → `production`, ff-only). Этап 5 и хвосты — в конце.

## Этап 1 — шкалы уровней
- 8 уровней платформы, рейтинг 1.00–7.00. Таблицы `level_scales`, `level_scale_items`, `level_scale_changes`.
- `app/Services/LevelScaleService.php` — шкала контекста (организатор → регион → бренд → платформа), `platformLevelForRating()`, `itemForRating()`, `shiftDownOneLevel()`.
- Уровни детей — одна константа (1–4). Подросткам доступны все уровни, но выше «Средний» (рейтинг > 3.49) — «ждёт подтверждения» (решение владельца 11.12, вариант Б): `users.*_level_confirmed_at/by`.

## Этап 2 — рейтинг игрока
- `app/Services/PlayerRatingService.php`: `rating()`, `effectiveRating()` (подросток без подтверждения — потолок `UNCONFIRMED_CAP` 3.49), `needsConfirmation()`, `set()`, журнал правок и откат.
- Источники: `self`, `test`, `organizer`, `games`, `migration` (старые уровни переведены в рейтинг: 947 классика / 708 пляж).
- Объединение учёток и пустышек (`UserMergeService`) — рейтинг по надёжности источника, журнал, голоса, история.
- UI: `<x-level-pill>` — единая пилюля «Ср · 3.00» (нет уровня — «!?», подросток без подтверждения — часики); поле рейтинга text с точкой.

## Этап 3 — допуск по диапазону рейтинга
- Колонки `classic_/beach_rating_min|max` у events и occurrences (occurrence ?? event по каждой границе), в премиуме — две пары границ (классика, пляж).
- `app/Services/RatingRangeService.php`: `check()` (OK / NO_RATING / TOO_LOW / TOO_HIGH / PENDING), `overlaps()` для фильтра, `sqlCondition()`, `bounds()`, `label()`.
- Ползунок диапазона: `components/rating-slider.blade.php`, `public/js/rating-slider.js`, `public/assets/rating-slider.css`, поля `events/_partials/rating_range_fields.blade.php`.
- Фильтр рейтинга на `/events` и страницах школ — пересечение диапазонов.
- **Показ диапазона** (`rating_range_text()` в `helpers.php`): «3.50–4.99», «от 2.00», «до 3.99»; крайние значения не показываются (верх 7.00 → «от …», низ 1.00 → «до …», 1.00–7.00 — строки нет). Строки «Ваш рейтинг … подходит» убраны (11.12 после проверки на iPhone).
- Страница мероприятия: строка «Рейтинг:» с иконкой `rating` (`<x-menu-icon>`); «Ограничения» при `minors_policy='approval'` — «Только взрослые (18+), подростки — по одобрению организатора», при `strict` — «Строго 18+».

### Подростки на взрослых мероприятиях
- `events.minors_policy`: `approval` (по умолчанию, всем старым) | `strict`; виден в форме только при `age_policy=adult` (`events/_partials/minors_policy.blade.php`, вложенная `.card` с `height:auto` — у `.card` есть `height:100%`).
- `/org/minors` (`OrgMinorsController`): список подростков, подтверждение уровня, одобрение допуска.
- `organizer_minor_approvals` — одобрение подростка организатором; `organizer_minor_level_asks` — попытки записи с неподтверждённым уровнем (для списка и уведомления организатору).
- Допуск: подросток проходит по `effectiveRating`; если по настоящему рейтингу подходит (`realFits`) — запрос организатору.

## Этап 5 — заметки (не сделано)
- **Поправка по полу в смешанных рейтинговых играх:** при оценке силы команды вкладу женщин «минус один уровень», если женщин ≤ мужчин (`LevelScaleService::shiftDownOneLevel`; уже используется в `PlayerQualityService` для коэффициента состава).
- **Пересчёт рейтинга по общей истории игр после слияния учёток** — TODO в `UserMergeService` (сейчас переносятся только строки).

## Хвосты
- В git лежат `backend/config/services.php.bak` и `backend/resources/views/events/create.blade.php.bak` — проверить и удалить.
- Двойное «Все» в фильтре `/events` — разобраться.
- Уровень «Профи» цветом шкалы (чёрный) плохо читается текстом в тёмной теме в строке «Уровень» на странице мероприятия (`level_color(8)`); пилюля с обводкой исправлена.

## Стенды (Contabo, не в репозитории)
- Тесты: `/root/volley-testenv/run.sh --filter '…'` (Docker `volley-php83`, PostgreSQL `volley_test`, `phpunit.pgsql.xml`).
- Скрины и замеры закрытых страниц: стенд `http://localhost:18080` (`volley-shot-app`) + `/root/volley-testenv/shot.sh <путь> --vp 360x740,390x844,1280x800 --theme both --measure 'селектор'`; куки роли обновлять `shot_cookie2.php` (печатает куку — писать в файл самому).
- Публичные страницы прода: Playwright на Contabo, `/root/shots/*.py`.
- Подробно — Obsidian `Claude Memory/Volley/test-stands.md`.
