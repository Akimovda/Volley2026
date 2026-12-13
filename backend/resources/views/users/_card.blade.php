@php
    $age = $u->ageYears();
    $gender = (string)($u->gender ?? '');
    $genderClass = $gender === 'm' ? 'icon-male' : ($gender === 'f' ? 'icon-female' : '');
    
    $genderLabel = $gender === 'm' ? __('profile.idx_gender_m') : ($gender === 'f' ? __((is_null($age) || $age < 48 || $u->hide_age) ? 'profile.idx_gender_f_young' : 'profile.idx_gender_f') : null);

    $cityLabel = null;
    if ($u->city) {
        $cityLabel = $u->city->name . ($u->city->region_display ? ' <span class="d-inline-block f-13">(' . $u->city->region_display . ')</span>' : '');
    }

    $metaParts = array_values(array_filter([
        $cityLabel,
        !is_null($age) ? __('profile.card_age_years', ['n' => $age]) : null,
        $genderLabel,
        !empty($u->height_cm) ? __('profile.card_height_cm', ['n' => $u->height_cm]) : null,
    ]));

    $classic = $u->classic_level ?? null;
    $beach   = $u->beach_level ?? null;
    
    $classicLevel = !is_null($classic) && $classic !== '' ? (int)$classic : null;
    $beachLevel = !is_null($beach) && $beach !== '' ? (int)$beach : null;

    $levelScope = level_terminology_scope_for_user($u);

    $profileUrl = route('users.show', ['user' => $u->id]);
    $isPremium = $u->isPremium();
@endphp

<div data-aos="fade" class="card-ramka user-card">
    <div class="user-avatar-wrapper">
        <a href="{{ $profileUrl }}" class="user-avatar-link">
            <div class="user-avatar-img-wrapper {{ $isPremium ? 'avatar-premium' : '' }}">
                <img
                    src="{{ $u->profile_photo_url }}"
                    alt=""
                    class="user-card-avatar-img"
                    loading="lazy"
                />
            </div>
            
            <span class="user-card-name">
                @if(!empty($u->first_name) && !empty($u->last_name))
                    {{ $u->last_name }} {{ $u->first_name }}
                @else
                    {{ __('profile.card_user_n') }} #{{ $u->id }}
                @endif
            </span>
        </a>
    </div>
    
@if(!empty($metaParts))
    <div class="user-meta-list">
        @php
            $genderText = '';
            $ageText = '';
            $cityText = '';
            
            foreach($metaParts as $part) {
                if ($part === __('profile.idx_gender_m') || $part === __('profile.idx_gender_f') || $part === __('profile.idx_gender_f_young')) {
                    $genderText = $part;
                } elseif (str_contains($part, __('profile.card_age_years', ['n' => '']))) {
                    $ageText = $part;
                } elseif (str_contains($part, '(') && str_contains($part, ')')) {
                    $cityText = $part;
                }
            }
            // $cityLabel без региона (Москва/СПб — region_display=null для городов
            // федерального значения) не содержит скобок и не проходит guess-проверку
            // выше — назначаем явно, а не угадыванием по содержимому строки.
            if ($cityLabel && $cityText === '') {
                $cityText = $cityLabel;
            }
        @endphp
        
        @if($cityText)
            <div class="user-meta-item">
                <span class="user-meta-icon user-icon-city icon-map"></span>
                <span class="user-meta-text f-16">{!! $cityText !!}</span>
            </div>
        @endif
        
        @if($genderText || $ageText)
            <div class="user-meta-item">
                <span class="user-meta-icon user-icon-gender {{ $genderClass }}"></span>
                <span class="user-meta-text f-16">
                    @if($genderText && $ageText)
                        {{ $genderText }}, {{ $ageText }}
                    @elseif($genderText)
                        {{ $genderText }}
                    @elseif($ageText)
                        {{ $ageText }}
                    @endif
                </span>
            </div>
        @endif
    </div>
@endif
@if($isPremium)
	    <div class="user-meta-list">
    <div class="user-meta-item mt-05">
        <span class="premium-badge-card"><span class="user-meta-icon">👑</span>  <span class="user-meta-text f-16">{{ __('profile.card_premium') }}</span></span>
    </div>
	 </div>
@endif


{{-- Чувствительные поля закомментированы
@can('view-sensitive-profile', $u)
    @php
        $sensParts = [];
        if (!empty($u->patronymic)) $sensParts['patronymic'] = 'Отчество: ' . $u->patronymic;
        if (!empty($u->phone)) $sensParts['phone'] = 'Телефон: ' . $u->phone;
    @endphp
    
    @if(!empty($sensParts))
        <div class="user-sensitive-list">
            @foreach($sensParts as $type => $line)
                @php
                    $iconClass = 'icon-' . $type;
                @endphp
                
                <div class="user-sensitive-item">
                    <span class="user-sensitive-icon {{ $iconClass }}"></span>
                    <span class="user-sensitive-text f-16">{{ $line }}</span>
                </div>
            @endforeach
        </div>
    @endif
@endcan
--}}
    

    
    <div class="user-levels">
        <div class="user-level">
            <div class="user-level-label" title="{{ __('profile.card_lvl_classic') }}"><x-ico name="ball" /> <span>{{ __('profile.card_lvl_classic') }}</span></div>
            <div class="user-level-value"><x-rating-badge :user="$u" dir="classic" /><x-level-pill :user="$u" dir="classic" :scope="$levelScope" full="true" /><x-rating-delta :user-id="$u->id" dir="classic" /></div>
        </div>
        <div class="user-level">
            <div class="user-level-label" title="{{ __('profile.card_lvl_beach') }}"><x-ico name="beach" /> <span>{{ __('profile.card_lvl_beach') }}</span></div>
            <div class="user-level-value"><x-rating-badge :user="$u" dir="beach" /><x-level-pill :user="$u" dir="beach" :scope="$levelScope" full="true" /><x-rating-delta :user-id="$u->id" dir="beach" /></div>
        </div>
    </div>
</div>