{{-- «Команды, школы, тренер, Premium» — блоки из бывшего раздела «Игра и подписки» настроек; теперь на дашборде /profile --}}
				{{-- ===== МОИ КОМАНДЫ ===== --}}
				@php $myUserTeams = \App\Models\UserTeam::where('user_id', auth()->id())->withCount('members')->orderByDesc('created_at')->limit(10)->get(); @endphp
				<div class="ramka">
					<div class="section-title-row section-title-row--inline">
						<h2 class="h2-ico"><x-ico name="users" size="1.2em" /> Мои команды</h2>
						<a href="{{ route('user.teams.create') }}" class="btn btn-small">{{ __('profile.my_teams_create') }}</a>
					</div>
					@if($myUserTeams->isNotEmpty())
					@foreach($myUserTeams as $ut)
					<div class="card mb-1 d-flex between fvc">
						<div>
							<div class="b-600">{{ $ut->name }}</div>
							<div class="f-14 mt-05" style="opacity:.6">
								{{ $ut->direction === 'beach' ? 'Пляжный' : 'Классический' }}
								@if($ut->subtype) · {{ $ut->subtype }}@endif
								· {{ $ut->members_count }} {{ $ut->members_count === 1 ? 'игрок' : ($ut->members_count < 5 ? 'игрока' : 'игроков') }}
							</div>
						</div>
						<div class="d-flex gap-1">
							<a href="{{ route('user.teams.edit', $ut->id) }}" class="btn btn-small btn-secondary">Изменить</a>
							<form method="POST" action="{{ route('user.teams.destroy', $ut->id) }}"
								onsubmit="return confirm('Удалить команду «{{ addslashes($ut->name) }}»?')">
								@csrf @method('DELETE')
								<button class="btn btn-small btn-danger"><x-ico name="x" /></button>
							</form>
						</div>
					</div>
					@endforeach
					@else
					<p class="f-15" style="opacity:.7">{{ __('profile.my_teams_empty') }}</p>
					@endif
				</div>

				@if(auth()->check() && (auth()->user()->isOrganizer() || auth()->user()->isAdmin()))
				@php
				$mySchools = \App\Models\VolleyballSchool::where('organizer_id', auth()->id())->get();
				$allSchools = auth()->user()->isAdmin()
				? \App\Models\VolleyballSchool::with('organizer:id,first_name,last_name')->orderBy('name')->get()
				: collect();
				@endphp
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="building" size="1.2em" /> {{ __('profile.sec_schools') }}</h2>
					
					@if(auth()->user()->isAdmin() && $allSchools->isNotEmpty())
					<div class="b-600 mb-1 f-16">{{ __('profile.schools_admin_all') }}</div>
					@foreach($allSchools as $s)
					<div class="d-flex between fvc mb-1 card">
						<div class="d-flex fvc gap-2">
							@php $sLogo = $s->getFirstMediaUrl('logo', 'thumb'); @endphp
							@if($sLogo)<img src="{{ $sLogo }}" alt="" style="width:3.2rem;height:3.2rem;border-radius:50%;object-fit:cover">@endif
							<div>
								<div class="b-600">{{ $s->name }}</div>
								<div class="f-14" style="opacity:.6">{{ trim($s->organizer?->first_name . ' ' . $s->organizer?->last_name) }} · <x-ico :name="$s->is_published ? 'check' : 'clock'" /></div>
							</div>
						</div>
						<div class="d-flex gap-1">
							<a href="{{ route('volleyball_school.show', $s->slug) }}" class="btn btn-small btn-secondary"><x-ico name="eye" /></a>
							<a href="{{ route('volleyball_school.edit') }}?id={{ $s->id }}" class="btn btn-small btn-secondary"><x-ico name="pencil" /></a>
						</div>
					</div>
					@endforeach
					<div class="mt-2">
						<a href="{{ route('volleyball_school.create') }}" class="btn btn-secondary">{{ __('profile.schools_admin_create_btn') }}</a>
					</div>
					
					@elseif($mySchools->isNotEmpty())
					@php $s = $mySchools->first(); $sLogo = $s->getFirstMediaUrl('logo', 'thumb'); @endphp
					<div class="d-flex fvc gap-2 mb-2">
						@if($sLogo)<img src="{{ $sLogo }}" alt="logo" style="width:4rem;height:4rem;border-radius:50%;object-fit:cover">@endif
						<div>
							<div class="b-600">{{ $s->name }}</div>
							<div class="f-14 mt-05" style="opacity:.6"><x-ico :name="$s->is_published ? 'check' : 'clock'" /> {{ $s->is_published ? __('profile.schools_published') : __('profile.schools_hidden') }}</div>
						</div>
					</div>
					<div class="d-flex gap-1">
						<a href="{{ route('volleyball_school.show', $s->slug) }}" class="btn btn-secondary">{{ __('profile.schools_open_btn') }}</a>
						<a href="{{ route('volleyball_school.edit') }}?id={{ $s->id }}" class="btn btn-secondary">{{ __('profile.schools_edit_btn') }}</a>
					</div>
					
					@else
					<p>{{ __('profile.schools_lead') }}</p>
					<a href="{{ route('volleyball_school.create') }}" class="btn">{{ __('profile.schools_create_btn') }}</a>
					@endif
				</div>
				@endif
				
				<div class="ramka">
					<h2 class="-mt-05 h2-ico"><x-ico name="user-check" size="1.2em" /> {{ __('trainers.profile_section_title') }}</h2>
					@php $myTrainerProfile = auth()->user()->trainerProfile; @endphp
					@php
						$trMemberships = auth()->user()->schoolMemberships()->with('school:id,name,slug')->get();
						$trPending = $trMemberships->where('status', \App\Models\SchoolTrainer::STATUS_PENDING);
						$trConfirmed = $trMemberships->where('status', \App\Models\SchoolTrainer::STATUS_CONFIRMED);
					@endphp
					@if($trPending->isNotEmpty())
					<h3 class="mb-1">{{ __('trainers.pending_invites_title') }}</h3>
					@foreach($trPending as $membership)
					<div class="card mb-1" style="height:auto;">
						<div class="d-flex fvc between" style="flex-wrap:wrap;gap:8px;">
							<div class="b-600">{{ $membership->school?->name ?? ('#' . $membership->school_id) }}</div>
							<div class="d-flex" style="gap:8px;">
								<form method="POST" action="{{ route('trainer.memberships.confirm', $membership) }}">@csrf
									<button type="submit" class="btn btn-small">{{ __('trainers.membership_confirm_btn') }}</button>
								</form>
								<form method="POST" action="{{ route('trainer.memberships.decline', $membership) }}">@csrf
									<button type="submit" class="btn btn-secondary btn-small">{{ __('trainers.membership_decline_btn') }}</button>
								</form>
							</div>
						</div>
					</div>
					@endforeach
					@endif
					@if($trConfirmed->isNotEmpty())
					<h3 class="mb-1">{{ __('trainers.my_schools_title') }}</h3>
					@foreach($trConfirmed as $membership)
					<div class="card mb-1" style="height:auto;">
						<div class="d-flex fvc between" style="flex-wrap:wrap;gap:8px;">
							<div class="b-600">{{ $membership->school?->name ?? ('#' . $membership->school_id) }}</div>
							@if($membership->can_view_analytics)
							<a href="{{ route('volleyball_school.trainers.analytics', [$membership->school_id, $membership->id]) }}" class="btn btn-secondary btn-small">{{ __('trainers.analytics_btn') }}</a>
							@endif
						</div>
					</div>
					@endforeach
					@endif
					@if($myTrainerProfile)
						<p>{{ __('trainers.profile_section_lead_exists') }}</p>
						<a href="{{ url('/profile/complete?section=trainer#trainer') }}" class="btn btn-secondary">{{ __('trainers.profile_section_btn_edit') }}</a>
					@else
						<p>{{ __('trainers.profile_section_lead_create') }}</p>
						<a href="{{ url('/profile/complete?section=trainer#trainer') }}" class="btn">{{ __('trainers.profile_section_btn_create') }}</a>
					@endif
				</div>
				
				<div class="ramka">
					@php $activePremium = auth()->user()->activePremium(); @endphp
					<h2 class="-mt-05 h2-ico"><x-ico name="crown" size="1.2em" /> {{ __('profile.sec_premium') }}</h2>
					<div class="card">
						@if($activePremium)
						<div class="d-flex between gap-1 fvc card-actions-row">
							<div class="card-actions-info">
								<div class="f-18 b-600" style="color:#f5c842;">{{ __('profile.premium_active') }}</div>
								<div class="f-15 mt-05" style="opacity:.6;">
									{{ __('profile.premium_until', ['date' => $activePremium->expires_at->format('d.m.Y')]) }}
									· {{ match($activePremium->plan) {
									'trial'   => __('profile.premium_plan_trial'),
									'month'   => __('profile.premium_plan_month'),
									'quarter' => __('profile.premium_plan_quarter'),
									'year'    => __('profile.premium_plan_year'),
									} }}
								</div>
							</div>
							<div class="d-flex gap-1 flex-wrap card-actions-buttons">
								<a href="{{ route('premium.settings') }}" class="btn btn-secondary">{{ __('profile.premium_settings_btn') }}</a>
								<a href="{{ route('premium.index') }}" class="btn btn-secondary">{{ __('profile.premium_renew_btn') }}</a>
							</div>
						</div>
						@else
						<div class="row row2">
							<div class="col-md-8">
								<div class="f-17 b-600 mb-1">{{ __('profile.premium_offer_title') }}</div>
								<ul class="list f-15">
									<li><x-ico name="crown" /> {{ __('profile.premium_offer_li_1') }}</li>
									<li><x-ico name="medal" /> {{ __('profile.premium_offer_li_2') }}</li>
									<li><x-ico name="users" /> {{ __('profile.premium_offer_li_3') }}</li>
									<li><x-ico name="chart" /> {{ __('profile.premium_offer_li_4') }}</li>
									<li><x-ico name="bell" /> {{ __('profile.premium_offer_li_5') }}</li>
									<li><x-ico name="zap" /> {{ __('profile.premium_offer_li_6') }}</li>
								</ul>
							</div>
							<div class="col-md-4 text-center" style="display:flex;flex-direction:column;justify-content:center;gap:1rem;">
								<a href="{{ route('premium.index') }}" class="btn"><x-ico name="crown" /> {{ __('profile.premium_subscribe_btn') }}</a>
								<div class="f-14" style="opacity:.5;">{{ __('profile.premium_price_from') }}</div>
							</div>
						</div>
						@endif
					</div>
				</div>
