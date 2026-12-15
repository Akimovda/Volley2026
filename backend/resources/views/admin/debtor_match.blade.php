<x-voll-layout body_class="admin-debtor-match-page">
<x-slot name="title">Перенос блокировки</x-slot>
<x-slot name="h1">⚠️ Перенос блокировки</x-slot>

<div class="container"><div class="ramka">
    @if(!$info)
        <p>Запись уже обработана или устарела — переносить нечего.</p>
    @else
        <p>Новый аккаунт: <a href="{{ url('/user/'.$user->id) }}">{{ trim(($user->last_name ?? '').' '.($user->first_name ?? '')) ?: '#'.$user->id }}</a> (#{{ $user->id }}).</p>
        <p>Совпал с удалённым должником <b>только по телефону или email</b>, идентификатор входа (Telegram/VK/MAX/Yandex/Google/Apple) не совпал — автоматически не переносилось.</p>
        <p>Будет перенесено: банов — {{ $info['bans'] }}, неоплаченных наличных — {{ $info['payments'] }}. Игрок и организатор получат уведомление.</p>
        <form method="POST" action="{{ route('admin.debtor_matches.confirm', ['key' => $key, 'user' => $user->id]) }}">
            @csrf
            <button type="submit" class="btn">Перенести</button>
            <a class="btn btn-outline" href="{{ route('admin.users.show', $user) }}">Не переносить</a>
        </form>
    @endif
</div></div>
</x-voll-layout>
