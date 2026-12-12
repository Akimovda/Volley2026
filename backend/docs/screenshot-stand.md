# Стенд для скриншотов и замеров вёрстки (Contabo)

Работает только на Contabo (`/root/volley-testenv`, вне git). Прод не трогаем.

## Что это
- Локальный `php artisan serve` на `http://localhost:18080` из рабочего дерева `/root/repo-check/Volley2026` (контейнер `volley-php83`, `.env.testing`, БД `volley_test`, файловые сессии). Правки в репо видны сразу, деплоить не надо.
- Если порт не отвечает: `curl -s -o /dev/null -w "%{http_code}" localhost:18080/`; запуск — см. `/root/volley-testenv/run.sh` и `php-env.sh`.
- PHP на самом Contabo нет: синтаксис — `ssh prod php -l < файл`; php-скрипты на стенде — `/root/volley-testenv/php-env.sh script.php`.

## Скрины (Puppeteer в docker `ghcr.io/puppeteer/puppeteer`)
| Скрипт | Что делает |
|---|---|
| `set.sh` | свой набор: `PAGES=/profile/settings,/events VPS=375,1280 ./set.sh` — обе темы, полностраничные PNG в `/root/volley-testenv/shots/set_<путь>_<ширина>_<тема>.png`, в stdout JSON-замеры (display баннера, высота hero, position/top шапки до и после прокрутки, горизонтальный оверфлоу). Раскрывает `#pset-account/logins/notifications` |
| `shot.sh` | `tools/shot.mjs` из репо (`--base http://localhost:18080`) |
| `lvl.sh` | /level_players, 375/768/1280, гость/вошедший |
| `shots_all.sh`, `teen_shots.sh` | наборы по рейтингу/подросткам |

Вошедший пользователь — куки из `shot_cookie_*.txt` (adult, teen, none, clock, org, admin). Куку роли перегенерировать `php-env.sh shot_cookie2.php` и записать в файл из вывода.

## Грабли
- Фиксированная шапка (`.fix-header`) в **полностраничном** снимке попадает в середину страницы — это артефакт. Реальное положение смотреть в замере `hdrTop`/`hdrTopScrolled` (должно быть одинаковым).
- Тёмная тема в скрипте включается классом `body.dark`.
- Баннер hero (`.top-section-img`) скрыт правилом в конце `public/assets/style.css` (≤576px, `.is-app`, `.inapp-browser`, `.tg-inapp-browser`); класс `inapp-browser` ставит inline-скрипт в `voll-layout.blade.php` по User-Agent.
- Telegram-карточка в «Входах» на стенде показывает «Ошибка настройка бота» — нет токена бота в `.env.testing`, не баг.
