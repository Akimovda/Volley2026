{{-- /pages/rating-info — «Как считается рейтинг» (адрес оставлен: на него есть старые ссылки, в т.ч. в ботах). Тот же текст, что в окне «i». --}}
<x-voll-layout body_class="rating-info-page">
<x-slot name="title">{{ __('levelinfo.rules_title') }}</x-slot>
<x-slot name="h1">{{ __('levelinfo.rules_title') }}</x-slot>
<x-slot name="t_description">{{ __('levelinfo.rules_intro') }}</x-slot>
<x-slot name="breadcrumbs">
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <a href="{{ route('players.rating') }}" itemprop="item"><span itemprop="name">{{ __('players.rating_title') }}</span></a>
        <meta itemprop="position" content="2">
    </li>
    <li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
        <span itemprop="name">{{ __('levelinfo.rules_title') }}</span>
        <meta itemprop="position" content="3">
    </li>
</x-slot>
<x-slot name="d_description">
    <div class="d-flex gap-1 mt-2 flex-wrap">
        <a href="{{ route('players.rating') }}" class="btn btn-secondary"><x-ico name="arrow-left" /> {{ __('players.rating_title') }}</a>
        <a href="{{ route('level_players') }}" class="btn btn-secondary"><x-ico name="medal" /> {{ __('levelinfo.to_levels') }}</a>
    </div>
</x-slot>

<div class="container">
    <div class="ramka">
        @include('pages._rating_rules')
    </div>
</div>
</x-voll-layout>
