{{-- Строка о человеке: [пол] Мужчина · 46 лет · [булавка] Москва. Общий партиал: шапка дашборда и карточка «Аккаунт» в настройках.
     Параметры: $u (User). Пустые части пропускаются; если всё пусто — ничего не выводится. --}}
@php
	$__pmAge = $u->ageYears();
	$__pm = [];
	if ($u->gender === 'm') { $__pm[] = ['ico' => 'male', 't' => __('profile.pers_gender_m')]; }
	elseif ($u->gender === 'f') { $__pm[] = ['ico' => 'female', 't' => __(($__pmAge === null || $__pmAge < 48) ? 'profile.pers_gender_f_young' : 'profile.pers_gender_f')]; }
	if (!is_null($__pmAge)) { $__pm[] = ['ico' => null, 't' => trans_choice('profile.age_years_n', $__pmAge)]; }
	if ($u->city?->name) { $__pm[] = ['ico' => 'pin', 't' => $u->city->name]; }
@endphp
@if(count($__pm))
	<div class="pset-acc-meta">@foreach($__pm as $__m){{ $loop->first ? '' : ' · ' }}<span class="pset-acc-part">@if($__m['ico'])<x-ico :name="$__m['ico']" /> @endif{{ $__m['t'] }}</span>@endforeach</div>
@endif
