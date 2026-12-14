{{-- resources/views/profile/notification-channels.blade.php --}}
<x-voll-layout body_class="profile-page">

    <x-slot name="title">{{ __('profile.nch_title') }}</x-slot>
    <x-slot name="h1">{{ __('profile.nch_title') }}</x-slot>
    <x-slot name="h2">{{ __('profile.nch_h2') }}</x-slot>
    <x-slot name="t_description">{{ __('profile.nch_t_description') }}</x-slot>

    <x-slot name="breadcrumbs">
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <a href="{{ route('profile.dashboard') }}" itemprop="item"><span itemprop="name">{{ __('profile.nch_breadcrumb') }}</span></a>
            <meta itemprop="position" content="2">
        </li>
        <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
            <span itemprop="name">{{ __('profile.nch_breadcrumb_self') }}</span>
            <meta itemprop="position" content="3">
        </li>
    </x-slot>

    <div class="container nch-page">

        {{-- ======= ИНСТРУКЦИЯ ======= --}}
        <div class="ramka">
            <div class="alert alert-info mb-2">
                <div class="alert-title b-700 f-17 h2-ico"><x-ico name="help" size="1.2em" /> {{ __('profile.nch_help_title') }}</div>
                <p class="mt-1 mb-0">
                    Это ваш чат или канал в <strong>Telegram</strong> / <strong>MAX</strong>,
                    куда наш бот автоматически отправляет анонсы ваших мероприятий.
                    Для <strong>ВКонтакте</strong> анонсы публикуются прямо на стене вашего сообщества —
                    через ключ доступа (см. блок ниже).
                </p>
            </div>

            <h3 class="mt-0 h2-ico"><x-ico name="clipboard" size="1.2em" /> {{ __('profile.nch_howto_h3') }}</h3>

            <div class="row">
                <div class="col-md-4">
                    <div class="card h-100">
                        <div class="text-center mb-05"><span style="display:inline-flex;align-items:center;justify-content:center;width:3.8rem;height:3.8rem;border-radius:50%;background:#2563eb;color:#fff;font-weight:700;font-size:2rem">1</span></div>
                        <div class="b-700 f-16 text-center mb-05">{{ __('profile.nch_step1_title') }}</div>
                        <p class="f-14 mb-0">
                            В блоке <strong>«Подключить канал»</strong> выберите платформу
                            (Telegram или MAX), придумайте название — и нажмите кнопку.
                            Сервис сгенерирует уникальную ссылку-приглашение.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100">
                        <div class="text-center mb-05"><span style="display:inline-flex;align-items:center;justify-content:center;width:3.8rem;height:3.8rem;border-radius:50%;background:#7c3aed;color:#fff;font-weight:700;font-size:2rem">2</span></div>
                        <div class="b-700 f-16 text-center mb-05">{{ __('profile.nch_step2_title') }}</div>
                        <p class="f-14 mb-0">
                            Нажмите кнопку «Открыть» — откроется мессенджер.
                            Выберите свою группу или канал и добавьте бота
                            <strong>с правами администратора</strong>.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card h-100">
                        <div class="text-center mb-05"><span style="display:inline-flex;align-items:center;justify-content:center;width:3.8rem;height:3.8rem;border-radius:50%;background:#16a34a;color:#fff;font-weight:700;font-size:2rem">3</span></div>
                        <div class="b-700 f-16 text-center mb-05">{{ __('profile.nch_step3_title') }}</div>
                        <p class="f-14 mb-0">
                            Бот автоматически отметит канал как подтверждённый.
                            Обновите страницу — увидите его в списке с бейджем
                            <span class="badge badge-sm badge-green">подтверждён</span>.
                        </p>
                    </div>
                </div>
            </div>

            {{-- Пошаговки для Telegram и MAX --}}
            <h3 class="h2-ico"><x-ico name="globe" size="1.2em" /> {{ __('profile.nch_platforms_h3') }}</h3>

            <div class="tabs-content">
                <div class="tabs">
                    <div class="tab active" data-tab="howto-tg"><x-ico name="send" /> Telegram</div>
                    <div class="tab" data-tab="howto-max"><x-ico name="message" /> MAX</div>
                    <div class="tab-highlight"></div>
                </div>
                <div class="tab-panes">

                    <div class="tab-pane active" id="howto-tg">
                        @php $tgBot = '@' . config('services.telegram.bot_username', 'VolleyEvents_bot'); @endphp
                        <p class="f-14 mb-1">
                            <strong>Наш бот:</strong>
                            <a href="https://t.me/{{ ltrim($tgBot, '@') }}" target="_blank" rel="noopener" class="link b-700">{{ $tgBot }}</a>
                        </p>

                        <div class="b-700 f-15 mt-1 mb-05">Способ 1 — для группы / супергруппы (быстрый)</div>
                        <ol class="list">
                            <li>Создайте или откройте свою <strong>группу / супергруппу</strong> в Telegram.</li>
                            <li>В блоке ниже выберите <strong>Telegram</strong>, укажите название и нажмите <strong>«Создать ссылку привязки»</strong>.</li>
                            <li>Нажмите кнопку <strong>«Подключить Telegram»</strong> — откроется список ваших чатов.</li>
                            <li>Выберите нужную группу — бот добавится автоматически.</li>
                            <li><x-ico name="warn" /> Дайте боту права <strong>администратора</strong> — иначе он не сможет публиковать сообщения.</li>
                            <li>Бот пришлёт подтверждение в чат. Обновите эту страницу.</li>
                        </ol>

                        <div class="b-700 f-15 mt-2 mb-05">Способ 2 — для канала (ручное добавление)</div>
                        <p class="f-13 mb-1" style="opacity:.8">
                            Telegram часто <strong>не показывает каналы</strong> в списке выбора при нажатии на ссылку привязки —
                            это особенность Telegram. Используйте этот способ:
                        </p>
                        <ol class="list">
                            <li>Откройте свой <strong>канал</strong> → <x-ico name="sliders" /> Управление каналом → <strong>Администраторы</strong> → «Добавить администратора».</li>
                            <li>Найдите бота по имени <strong>{{ $tgBot }}</strong> и добавьте его. Обязательно включите право <strong>«Публикация сообщений»</strong>.</li>
                            <li>В блоке ниже выберите <strong>Telegram</strong>, укажите название и нажмите <strong>«Создать ссылку привязки»</strong>.</li>
                            <li>Скопируйте из созданной ссылки часть <code>bind_…</code> (после <code>=</code>) — это ваш токен привязки.</li>
                            <li>В <strong>самом канале</strong> опубликуйте сообщение: <code>/start bind_ВАШ_ТОКЕН</code>.</li>
                            <li>Бот ответит «<x-ico name="check" /> Telegram-чат подключён». Обновите эту страницу.</li>
                        </ol>
                    </div>

                    <div class="tab-pane" id="howto-max">
                        @php
                            $maxBotLink = rtrim((string) config('services.max.bot_link', ''), '/');
                            $maxBotHandle = (string) config('services.max.bot_nick', '@VolleyEvents'); // бот ищется в MAX по нику
                        @endphp
                        @if($maxBotHandle !== '')
                        <p class="f-14 mb-1">
                            <strong>Наш бот:</strong>
                            @if($maxBotLink !== '')
                            <a href="{{ $maxBotLink }}" target="_blank" rel="noopener" class="link b-700">{{ $maxBotHandle }}</a>
                            @else
                            <span class="b-700">{{ $maxBotHandle }}</span>
                            @endif
                            <span class="text-muted">— найдите его в поиске MAX по нику</span>
                        </p>
                        @endif
                        <ol class="list">
                            <li>Создайте или откройте свой <strong>чат в MAX</strong>.</li>
                            <li>Добавьте в чат нашего бота{{ $maxBotHandle !== '' ? ' '.$maxBotHandle : '' }} (найдите его в поиске MAX по нику) <strong>с правами администратора</strong>. Без этого шага список чатов будет пустым.</li>
                            <li>В блоке ниже выберите <strong>MAX</strong> и нажмите <strong>«Создать ссылку привязки»</strong>.</li>
                            <li>Нажмите <strong>«Открыть MAX»</strong> — откроется бот с уже переданным токеном.</li>
                            <li>Бот покажет список чатов — выберите нужный.</li>
                            <li>Готово! Обновите страницу.</li>
                        </ol>
                    </div>

                </div>
            </div>

            <div class="alert alert-warning mt-2 mb-0">
                <strong><x-ico name="bulb" /> Совет:</strong> можно подключить <strong>несколько каналов</strong> на разных платформах —
                анонсы дублируются во все подтверждённые каналы одновременно.
                Ссылка привязки действительна <strong>30 минут</strong>.
            </div>
        </div>

        {{-- Flash --}}
        @if(session('status'))
            <div class="ramka"><div class="alert alert-success">{{ session('status') }}</div></div>
        @endif
        @if(session('error'))
            <div class="ramka"><div class="alert alert-error">{{ session('error') }}</div></div>
        @endif

        @if(request()->boolean('bound'))
            <div class="ramka"><div class="alert alert-success"><x-ico name="check" /> Готово: привязка завершена, список ниже обновлён.</div></div>
        @endif

        @php $bindInstruction = session('bind_instruction'); @endphp

        @if(!empty($bindInstruction))
        <div class="ramka" id="bind-result">
            <div class="alert alert-success">
                <div class="alert-title b-700 f-17">
                    <x-ico name="check" /> Ссылка для привязки {{ strtoupper($bindInstruction['platform'] ?? '') }} создана
                </div>
                <p class="mt-1">{{ $bindInstruction['message'] ?? '' }}</p>

                <div class="b-700 f-16 mt-2 mb-05"><x-ico name="clipboard" /> Что делать дальше:</div>
                @if(!empty($bindInstruction['instruction']))
                    <div class="f-15 pre-line">{{ $bindInstruction['instruction'] }}</div>
                @endif

                @if(!empty($bindInstruction['link']))
                    <div class="mt-2">
                        <a href="{{ $bindInstruction['link'] }}" target="_blank" rel="noopener"
                           class="btn btn-primary">
                            <x-ico name="arrow-right" /> {{ $bindInstruction['button_text'] ?? 'Открыть' }}
                        </a>
                    </div>
                @endif

                @if(($bindInstruction['platform'] ?? '') !== 'max' && !empty($bindInstruction['command']))
                    <div class="mt-2">
                        <div class="f-14 b-600 mb-05">Команда для отправки боту:</div>
                        <code class="code-block">{{ $bindInstruction['command'] }}</code>
                    </div>
                @endif

                <div class="f-13 text-muted mt-2">
                    ⏱ Ссылка действительна 30 минут. Страница обновится сама, когда привязка завершится в мессенджере.
                </div>
            </div>
        </div>
        @endif

        <div class="row nch-top-row">

            {{-- Левая колонка: подключить системный канал (Telegram / MAX) --}}
            <div class="col-lg-6">
                <div class="ramka">
                    <h3 class="mt-0 h2-ico"><x-ico name="megaphone" size="1.2em" /> Подключить канал</h3>
                    <p class="f-15 text-muted">Системный бот отправляет анонсы в ваш чат или канал.</p>

                    @if(($isPro ?? false) && ($personalBots ?? collect())->isNotEmpty())
                        <div class="alert alert-warning mb-1 f-14">
                            <x-ico name="warn" /> У вас подключён свой бот
                            @foreach($personalBots as $pf => $pu)
                                {{ strtoupper($pf) }}: <strong>&#64;{{ $pu }}</strong>@if(!$loop->last),@endif
                            @endforeach.
                            Ссылка ниже привяжет чат к <strong>системному</strong> боту. Чтобы анонсы шли от вашего бота —
                            используйте блок <a href="#personal-bot-tabs-wrap" class="link">«Организатор Pro — Свой бот»</a>
                            (токен вводить повторно не нужно — достаточно ID чата).
                        </div>
                    @endif

                    <form method="POST" action="{{ route('profile.notification_channels.bind') }}" class="form">
                        @csrf
                        <div class="card">
                            <label class="f-15 b-600 mb-05">Платформа</label>
                            <select name="platform" class="w-100">
                                <option value="telegram" {{ old('platform','telegram')==='telegram'?'selected':'' }}>Telegram</option>
                                <option value="max"      {{ old('platform')==='max'?'selected':'' }}>MAX</option>
                            </select>
                            @error('platform')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Создать ссылку привязки
                        </button>
                    </form>
                </div>
            </div>

            {{-- Правая колонка: подключённые каналы --}}
            <div class="col-lg-6">
                <div class="ramka">
                    <h3 class="mt-0 h2-ico"><x-ico name="check" size="1.2em" /> Подключённые каналы</h3>
                    <p class="f-15 text-muted">Только подтверждённые каналы доступны для анонсов.</p>

                    @if(($channels ?? collect())->isEmpty())
                        <div class="card text-muted f-15">Пока нет подключённых каналов.</div>
                    @else
                        @foreach($channels as $channel)
                        @php
                            $kind = $channel->meta['kind'] ?? '';
                            $isWall = $kind === 'vk_wall';
                            $isCommunity = $kind === 'vk_community';
                            $isVkOwned = $isWall || $isCommunity;
                        @endphp
                        <div class="card mb-1">
                            <div class="nch-channel-head">
                                <div class="nch-badges">
                                    @if($isCommunity)
                                        <span class="b-700 f-16"><x-ico name="users" /> VK сообщество</span>
                                    @elseif($isWall)
                                        <span class="b-700 f-16"><x-ico name="file-text" /> VK стена</span>
                                    @else
                                        <span class="b-700 f-16">{{ strtoupper($channel->platform) }}</span>
                                    @endif
                                    @if($channel->is_verified)
                                        <span class="badge badge-sm badge-green">подтверждён</span>
                                    @else
                                        <span class="badge badge-sm badge-yellow">ожидает</span>
                                    @endif
                                    @if(($channel->bot_type ?? 'system') === 'user')
                                        <span class="badge badge-sm badge-orange"><x-ico name="robot" /> свой бот{{ $channel->user_bot_username ? ' @'.$channel->user_bot_username : '' }}</span>
                                    @elseif(!$isVkOwned)
                                        <span class="badge badge-sm">системный</span>
                                    @endif
                                </div>
                                <div class="nch-actions">
                                    @if(($channel->bot_type ?? 'system') === 'user' && !$channel->is_verified)
                                        <form method="POST" action="{{ route('profile.personal_bot.recheck', $channel) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-small btn-primary"><x-ico name="refresh" /> Перепроверить</button>
                                        </form>
                                    @endif
                                    @if(($channel->bot_type ?? 'system') === 'user')
                                        <button onclick="document.getElementById('upd-{{ $channel->id }}').classList.toggle('d-none')"
                                                class="btn btn-small btn-secondary"><x-ico name="key" /></button>
                                    @endif
                                    <form method="POST"
                                          action="{{ route('profile.notification_channels.destroy', $channel) }}"
                                          onsubmit="return confirm('Удалить канал?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-small btn-danger"><x-ico name="x" /></button>
                                    </form>
                                </div>
                            </div>

                            <div class="f-15 b-600 mt-05">{{ $channel->title ?: 'Без названия' }}</div>
                            @if($isCommunity)
                                @if(!empty($channel->meta['group_screen_name']))
                                    <div class="f-13 text-muted">
                                        Сообщество:
                                        <a href="https://vk.com/{{ $channel->meta['group_screen_name'] }}" target="_blank" rel="noopener">
                                            {{ $channel->meta['group_name'] ?? $channel->meta['group_screen_name'] }}
                                        </a>
                                    </div>
                                @elseif(!empty($channel->meta['group_name']))
                                    <div class="f-13 text-muted">Сообщество: {{ $channel->meta['group_name'] }}</div>
                                @endif
                                @if(!$channel->is_verified)
                                    <div class="f-13 red mt-05"><x-ico name="warn" /> Ключ недействителен — привяжите сообщество заново</div>
                                @endif
                            @elseif($isWall && !empty($channel->meta['group_name']))
                                <div class="f-13 text-muted">Сообщество: {{ $channel->meta['group_name'] }}</div>
                            @else
                                <div class="f-13 text-muted">chat_id: {{ $channel->chat_id }}</div>
                            @endif
                            @if(!empty($channel->verified_at))
                                <div class="f-13 text-muted">Подтверждён: {{ $channel->verified_at->format('d.m.Y H:i') }}</div>
                            @endif
                            @if($channel->platform === 'telegram' && $channel->is_verified)
                                @php $__thr = \App\Support\TelegramTopic::normalize(($channel->meta ?? [])['message_thread_id'] ?? null); @endphp
                                @if($__thr)
                                    <div class="f-13 text-muted">{{ __('profile.notif_org_dest_topic', ['n' => $__thr]) }}</div>
                                @endif
                                @include('partials.channel-check', ['channel' => $channel, 'threadInput' => null])
                            @endif

                            @if(($channel->bot_type ?? 'system') === 'user')
                            <div id="upd-{{ $channel->id }}" class="d-none mt-1">
                                <form method="POST"
                                      action="{{ route('profile.personal_bot.update_token', $channel) }}"
                                      class="d-flex gap-05">
                                    @csrf @method('PATCH')
                                    <input type="text" name="bot_token" placeholder="Новый токен"
                                           class="flex-1 f-14" style="font-family:monospace">
                                    <button type="submit" class="btn btn-small btn-primary">Обновить</button>
                                </form>
                            </div>
                            @endif
                        </div>
                        @endforeach
                    @endif
                </div>
            </div>
        </div>

        {{-- VK Community (прямой токен) --}}
        <div class="ramka">
            <h3 class="mt-0 h2-ico"><x-ico name="users" size="1.2em" /> Привязать VK-сообщество</h3>
            <p class="f-15 mb-2">
                Анонсы будут публиковаться на стене вашего VK-сообщества.
                Бот не нужен — используется ключ доступа, который вы создаёте в настройках своего сообщества.
            </p>

            <div class="alert alert-info mb-2">
                <div class="b-700 f-15 mb-1">Как создать ключ доступа — 5 шагов</div>
                <ol class="list mb-0">
                    <li>Откройте ваше сообщество ВКонтакте → <strong>Управление</strong> → <strong>Работа с API</strong></li>
                    <li>Нажмите <strong>«Создать ключ»</strong></li>
                    <li>Отметьте права доступа:
                        <ul>
                            <li>Разрешить приложению доступ к управлению сообществом</li>
                            <li>Разрешить приложению доступ к стене сообщества</li>
                        </ul>
                    </li>
                    <li>Нажмите <strong>«Создать»</strong> и скопируйте полученный ключ</li>
                    <li>Вставьте адрес сообщества и ключ в поля ниже, нажмите <strong>«Привязать»</strong></li>
                </ol>
                <div class="f-13 text-muted mt-1">
                    <x-ico name="warn" /> Ключ хранится в зашифрованном виде и используется только для публикации анонсов.
                </div>
            </div>

            <form method="POST" action="{{ route('integrations.vk_community.bind') }}" class="form">
                @csrf
                <div class="card">
                    <label class="f-15 b-600 mb-05">Адрес сообщества VK <span class="red">*</span></label>
                    <input type="text" name="group_slug" value="{{ old('group_slug') }}"
                           placeholder="club12345678 или msk_volley или vk.com/club12345678"
                           class="w-100" required>
                    <div class="f-13 text-muted mt-05">Адрес из браузера или короткое имя сообщества</div>
                    @error('group_slug')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                </div>
                <div class="card">
                    <label class="f-15 b-600 mb-05">Ключ доступа сообщества VK <span class="red">*</span></label>
                    <input type="password" name="token" value=""
                           placeholder="Вставьте ключ доступа из «Управление → Работа с API»"
                           class="w-100" required style="font-family:monospace">
                    @error('token')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                </div>
                <button type="submit" class="btn btn-primary">
                    <x-ico name="users" /> Привязать VK-сообщество
                </button>
            </form>
        </div>

        {{-- Персональный бот --}}
        <div class="ramka">
            <h3 class="mt-0 h2-ico"><x-ico name="robot" size="1.2em" /> Организатор Pro — Свой бот</h3>
            <p class="f-15 text-muted">Анонсы от вашего персонального бота — брендинг и независимость от системного бота.</p>

            @if(!($isPro ?? false))
            <div class="card text-center" style="padding:2.5rem 2rem">
                <div style="margin-bottom:1rem"><x-ico name="lock" size="4rem" /></div>
                <div class="b-600 f-16 mb-1">Доступно в Организатор Pro</div>
                <div class="f-15 mb-2" style="opacity:.7">Подключите подписку чтобы использовать персонального бота для анонсов.</div>
                <a href="{{ route('organizer_pro.index') }}" class="btn"><x-ico name="star" /> Подключить Организатор Pro</a>
            </div>
            @else
            <div class="row" id="personal-bot-tabs-wrap">
                {{-- Вкладки --}}
                <div class="col-12 mb-1">
                    <div class="d-flex gap-05">
                        <button onclick="personalBotTab('telegram')" id="tab-btn-telegram"
                                class="btn btn-primary btn-small"><x-ico name="send" /> Telegram</button>
                        <button onclick="personalBotTab('max')" id="tab-btn-max"
                                class="btn btn-secondary btn-small"><x-ico name="message" /> MAX</button>
                    </div>
                </div>

                {{-- Telegram --}}
                <div id="personal-bot-tab-telegram" class="col-lg-8">
                    <div class="alert alert-info mb-1">
                        <strong>Инструкция:</strong> создайте бота через
                        <a href="https://t.me/BotFather" target="_blank">@BotFather</a>,
                        добавьте в канал/группу как администратора, вставьте токен и ID чата.
                    </div>
                    <form method="POST" action="{{ route('profile.personal_bot.telegram') }}" class="form">
                        @csrf
                        <div class="card">
                            <label class="f-15 b-600 mb-05">Токен бота @if(!isset($personalBots['telegram']))<span class="red">*</span>@endif</label>
                            <input type="text" name="bot_token" value="{{ old('bot_token') }}"
                                   placeholder="123456789:AAF..." class="w-100"
                                   style="font-family:monospace">
                            @if(isset($personalBots['telegram']))
                                <div class="f-13 text-muted mt-05">Оставьте пустым — будет использован уже подключённый &#64;{{ $personalBots["telegram"] }}.</div>
                            @endif
                            @error('bot_token')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                        </div>
                        <div class="card">
                            <label class="f-15 b-600 mb-05">ID чата / канала <span class="red">*</span></label>
                            <input type="text" name="chat_id" value="{{ old('chat_id') }}"
                                   placeholder="-1001234567890" class="w-100"
                                   style="font-family:monospace">
                            <div class="f-13 text-muted mt-05">Для канала/группы ID начинается с -100. Узнать через @userinfobot.</div>
                            @error('chat_id')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                        </div>
                        <div class="card">
                            <label class="f-15 b-600 mb-05">Название канала</label>
                            <input type="text" name="title" value="{{ old('title') }}"
                                   placeholder="Мой волейбольный канал" class="w-100">
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            Подключить Telegram-бота
                        </button>
                    </form>
                </div>

                {{-- MAX --}}
                <div id="personal-bot-tab-max" class="col-lg-8" style="display:none">
                    <div class="alert alert-info mb-1">
                        <strong>Инструкция:</strong> создайте бота в MAX, добавьте в чат как администратора,
                        скопируйте токен и ID чата.
                    </div>
                    <form method="POST" action="{{ route('profile.personal_bot.max') }}" class="form">
                        @csrf
                        <div class="card">
                            <label class="f-15 b-600 mb-05">Токен бота MAX @if(!isset($personalBots['max']))<span class="red">*</span>@endif</label>
                            <input type="text" name="bot_token" value="{{ old('bot_token') }}"
                                   placeholder="Токен от платформы MAX" class="w-100"
                                   style="font-family:monospace">
                            @error('bot_token')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                        </div>
                        <div class="card">
                            <label class="f-15 b-600 mb-05">ID чата <span class="red">*</span></label>
                            <input type="text" name="chat_id" value="{{ old('chat_id') }}"
                                   placeholder="ID чата в MAX" class="w-100"
                                   style="font-family:monospace">
                            @error('chat_id')<div class="red f-14 mt-05">{{ $message }}</div>@enderror
                        </div>
                        <div class="card">
                            <label class="f-15 b-600 mb-05">Название</label>
                            <input type="text" name="title" value="{{ old('title') }}"
                                   placeholder="Мой MAX чат" class="w-100">
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            Подключить MAX-бота
                        </button>
                    </form>
                </div>
            </div>
            @endif
        </div>

        {{-- Последние запросы привязки --}}
        <div class="ramka">
            <h3 class="mt-0 h2-ico"><x-ico name="link" size="1.2em" /> Последние запросы привязки</h3>
            <div class="table-scrollable">
                <div class="table-drag-indicator"></div>
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Платформа</th>
                            <th>Статус</th>
                            <th>Истекает</th>
                            <th>Токен</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse(($bindRequests ?? collect()) as $bind)
                        <tr>
                            <td class="b-700">#{{ $bind->id }}</td>
                            <td>{{ strtoupper($bind->platform) }}</td>
                            <td><span class="badge badge-sm">{{ $bind->status }}</span></td>
                            <td class="f-14">{{ $bind->expires_at?->format('d.m.Y H:i') ?? '—' }}</td>
                            <td><code class="f-13">{{ $bind->token }}</code></td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="text-muted f-14">Запросов нет.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <x-slot name="script">
    <script>
    function personalBotTab(tab) {
        ['telegram','max'].forEach(function(t) {
            var panel = document.getElementById('personal-bot-tab-' + t);
            var btn   = document.getElementById('tab-btn-' + t);
            if (panel) panel.style.display = (t === tab) ? '' : 'none';
            if (btn) {
                btn.className = (t === tab)
                    ? 'btn btn-primary btn-small'
                    : 'btn btn-secondary btn-small';
            }
        });
    }

    // Привязка завершается в мессенджере, а страница остаётся открытой: опрашиваем состояние и сами обновляемся,
    // чтобы пользователь увидел результат без выхода/входа в настройки.
    (function() {
        if (!document.getElementById('bind-result')) return;
        var url = @json(route('profile.notification_channels.state'));
        var done = @json(route('profile.notification_channels') . '?bound=1');
        var base = null, stopped = false, started = Date.now();
        function check() {
            if (stopped || Date.now() - started > 35 * 60 * 1000) return;
            fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    if (base === null) { base = d.sig; return; }
                    if (d.sig !== base) { stopped = true; window.location.href = done; }
                }).catch(function () {});
        }
        check();
        setInterval(check, 4000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
        window.addEventListener('focus', check);
    })();

    (function() {
        var target = document.getElementById('bind-result');
        if (!target) return;
        // Плавный скролл к блоку с инструкцией + кратковременная подсветка
        setTimeout(function() {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            target.style.transition = 'box-shadow .4s ease';
            target.style.boxShadow = '0 0 0 3px rgba(40,167,69,.45)';
            setTimeout(function() { target.style.boxShadow = ''; }, 2200);
        }, 100);
    })();
    </script>
    </x-slot>

</x-voll-layout>
