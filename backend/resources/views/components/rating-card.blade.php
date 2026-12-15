{{-- Карточка рейтинга направления (публичный профиль, вариант B как на дашборде):
     сверху направление слева и крупный рейтинг + розетка справа; ниже пилюля уровня слева, изменение ▲/▼ справа;
     шкала из 8 сегментов; доп. информация строками «Подпись: значение» (слот); внизу мелко «Подтверждён дд.мм» / «Как подтвердить? ›» + карандаш.
     @props user — игрок, dir (classic|beach), scope — шкала уровней. Данные — PlayerDashboardService::rating (те же, что на дашборде). --}}
@props(['user', 'dir' => 'classic', 'scope' => 'standard'])
@php
    $__r = app(\App\Services\PlayerDashboardService::class)->rating($user, $dir, $scope);
    $__dn = $dir === 'beach' ? __('profile.card_lvl_beach') : __('profile.card_lvl_classic');
@endphp
<div class="rcard">
    <div class="rcard-top">
        <span class="rcard-dir"><x-ico :name="$dir === 'beach' ? 'beach' : 'ball'" size="1.3em" /> {{ $__dn }}</span>
        @if($__r)
        <span class="rcard-val">
            <x-rating-badge :confirmed="$__r['confirmed']" :at="$__r['confirmed_at']" />
            <x-info-tip :text="$__r['hint']"><span class="rcard-num level-{{ $__r['level'] }}" style="color: {{ $__r['color'] }}">{{ $__r['num'] }}</span></x-info-tip>
        </span>
        @endif
    </div>
    <div class="rcard-mid">
        @if($__r)
            <span class="levelmark lvlpill pdash-pill level-{{ $__r['level'] }}" style="{{ level_pill_style($__r['level'], null) }}">{{ $__r['name'] }}</span>
            <x-rating-delta :user-id="$user->id" :dir="$dir" />
        @else
            <span class="levelmark lvlpill level-na">{{ __('levelscheme.no_rating') }}</span>
        @endif
    </div>
    @if($__r)<x-level-scale :level="$__r['level']" :scope="$scope" />@endif
    @if(trim((string) $slot) !== '')<div class="rcard-rows">{{ $slot }}</div>@endif
    @if($__r)<div class="rcard-foot">@include('user._rating_confirm_row', ['dir' => $dir])</div>@endif
</div>
