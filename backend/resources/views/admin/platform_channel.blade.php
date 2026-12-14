<x-voll-layout body_class="admin-page">
    <x-slot name="title">Общий канал платформы</x-slot>
    <x-slot name="h1">📣 Общий канал платформы</x-slot>
    <x-slot name="t_description">Канал для анонсов, доступный всем организаторам и их помощникам без подключения. В мероприятии он выключен по умолчанию — организатор ставит галку сам.</x-slot>

    @php
        $tz = \App\Support\DateTime::effectiveUserTz(auth()->user());
        $fmt = fn ($v) => $v ? \App\Support\DateTime::formatLocal($v, $tz, 'd.m.Y H:i') : '—';
    @endphp

    <div class="container">
        @if(session('status'))<div class="ramka"><div class="f-16 cs b-600">{{ session('status') }}</div></div>@endif
        @if(session('error'))<div class="ramka"><div class="alert alert-error">{{ session('error') }}</div></div>@endif

        <div class="ramka">
            <h2 class="-mt-05">Каналы</h2>
            @forelse($channels as $c)
                @php $res = $check[$c->id] ?? null; @endphp
                <div class="card mb-2">
                    <div class="b-600">
                        {{ $c->title ?: $c->chat_id }}
                        <span class="text-muted f-13">({{ strtoupper($c->platform) }} {{ $c->chat_id }}, владелец #{{ $c->user_id }})</span>
                    </div>
                    <div class="f-16 mt-1">
                        Статус:
                        @if(!$c->is_verified)<b>⚠️ не подтверждён (бот потерял доступ)</b>
                        @elseif($c->platform_enabled)<b>✅ включён — виден организаторам</b>
                        @else<b>⏸ выключен</b>@endif
                    </div>
                    @if($res)
                        <div class="f-14 mt-1">Проверка бота: <b>{{ strtoupper($res['level']) }}</b> — {{ $res['message'] }}</div>
                    @endif
                    <div class="d-flex gap-2 flex-wrap mt-2">
                        <form method="POST" action="{{ route('admin.platform_channel.toggle', $c) }}">
                            @csrf
                            <input type="hidden" name="enabled" value="{{ $c->platform_enabled ? 0 : 1 }}">
                            <button class="btn {{ $c->platform_enabled ? 'btn-secondary' : '' }}">{{ $c->platform_enabled ? 'Выключить' : 'Включить' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.platform_channel.check', $c) }}">
                            @csrf
                            <button class="btn btn-secondary">Проверить права бота</button>
                        </form>
                        <form method="POST" action="{{ route('admin.platform_channel.detach', $c) }}" onsubmit="return confirm('Убрать признак «общий»? Организаторы перестанут его видеть; уже опубликованные посты останутся.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-secondary">Больше не общий</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="alert alert-info">Общих каналов нет. Добавьте ниже.</div>
            @endforelse

            <details class="mt-2">
                <summary class="b-600">Добавить общий канал (Telegram или MAX)</summary>
                <form method="POST" action="{{ route('admin.platform_channel.store') }}" class="mt-2">
                    @csrf
                    <div class="row row2">
                        <div class="col-md-2"><div class="card"><label>Платформа</label>
                            <select name="platform"><option value="telegram" @selected(old('platform')==='telegram')>Telegram</option><option value="max" @selected(old('platform')==='max')>MAX</option></select></div></div>
                        <div class="col-md-4"><div class="card"><label>chat_id канала</label>
                            <input type="text" name="chat_id" value="{{ old('chat_id') }}" placeholder="-1001254514242" required></div></div>
                        <div class="col-md-4"><div class="card"><label>Название (для организаторов)</label>
                            <input type="text" name="title" value="{{ old('title') }}" placeholder="VolleyPlay.Club"></div></div>
                    </div>
                    <div class="f-13 text-muted mb-1">Системный бот должен быть в канале/группе администратором (Telegram: публикация, правка и удаление сообщений). Канал добавляется выключенным.</div>
                    <button class="btn">Проверить и добавить</button>
                </form>
            </details>
        </div>

        <div class="ramka">
            <h2 class="-mt-05">Запрет организаторам</h2>
            <div class="f-14 text-muted mb-1">Запрещённый организатор не видит общий канал; опубликованные ранее посты не удаляются, новые анонсы в канал не уходят.</div>
            @foreach($bans as $b)
                <div class="d-flex between fvc mb-1">
                    <div>#{{ $b->user_id }} {{ $b->name }} <span class="text-muted f-13">{{ $b->email }}</span>@if($b->reason) — {{ $b->reason }}@endif <span class="text-muted f-12">{{ $fmt($b->created_at) }}</span></div>
                    <form method="POST" action="{{ route('admin.platform_channel.unban', $b->user_id) }}">@csrf @method('DELETE')
                        <button class="btn btn-secondary btn-small">Снять запрет</button></form>
                </div>
            @endforeach
            <form method="POST" action="{{ route('admin.platform_channel.ban') }}" class="mt-2">
                @csrf
                <div class="row row2">
                    <div class="col-md-5"><div class="card"><label>Организатор (id или email)</label>
                        <input type="text" name="user" value="{{ old('user') }}" required></div></div>
                    <div class="col-md-5"><div class="card"><label>Причина (необязательно)</label>
                        <input type="text" name="reason" value="{{ old('reason') }}"></div></div>
                </div>
                <button class="btn btn-secondary">Запретить</button>
            </form>
        </div>

        <div class="ramka">
            <h2 class="-mt-05">Последние посты в канал</h2>
            @forelse($posts as $p)
                <div class="mb-1 f-16">
                    {{ $fmt($p->sent_at) }} ·
                    <a href="{{ route('events.show', ['event' => $p->event_id]) }}{{ $p->occurrence_id ? '?occurrence=' . $p->occurrence_id : '' }}">{{ $p->event_title }}</a>
                    · организатор <a href="{{ route('users.show', $p->organizer_id) }}">{{ $p->organizer_name ?: ('#' . $p->organizer_id) }}</a>
                    @if($p->url) · <a href="{{ $p->url }}" target="_blank" rel="noopener">пост</a>@endif
                    @if($p->announcement_finalized_at) <span class="text-muted f-12">(завершён)</span>@endif
                </div>
            @empty
                <div class="alert alert-info">Постов пока нет.</div>
            @endforelse
            @if($skips->isNotEmpty())
                <h3 class="mt-2">Не опубликовано (последние отказы)</h3>
                @foreach($skips as $s)
                    @php $why = json_decode((string) $s->meta, true)['reason'] ?? ''; @endphp
                    <div class="f-14 text-muted">{{ $fmt($s->created_at) }} · {{ $s->title }} ·
                        {{ match($why) {
                            'platform_channel_private_event' => 'приватное/закрытое мероприятие',
                            'platform_channel_organizer_banned' => 'организатору запрещён общий канал',
                            'platform_channel_platform_disabled' => 'общий канал выключен',
                            default => $why } }}</div>
                @endforeach
            @endif
        </div>
    </div>
</x-voll-layout>
