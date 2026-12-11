<x-voll-layout body_class="leagues-page">
	<x-slot name="title">{{ $league->name }}</x-slot>
	<x-slot name="h1">{{ $league->name }}</x-slot>

	<x-slot name="breadcrumbs">
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<a href="{{ route('leagues.public') }}" itemprop="item">
				<span itemprop="name">{{ __('seasons.leagues_show_breadcrumb') }}</span>
			</a>
			<meta itemprop="position" content="2">
		</li>
		<li itemprop="itemListElement" itemscope itemtype="http://schema.org/ListItem">
			<span itemprop="name">{{ $league->name }}</span>
			<meta itemprop="position" content="3">
		</li>
	</x-slot>



	<x-slot name="t_description">
		{{ $league->direction === 'beach' ? __('seasons.leagues_dir_beach_short') : __('seasons.leagues_dir_classic_short') }}
		@if($league->description)
			· {{ $league->description }}
		@endif
	</x-slot>

	<div class="container">

		<div class="row row2">
		<div class="col-lg-4 col-xl-3 order-1 order-lg-1">
		<div class="sticky">
		<div class="ramka">
			<div class="text-center">
				@if($league->logo_url)
				<div class="profile-avatar mb-3">
					<img src="{{ $league->logo_url }}" alt="logo">
				</div>
				@endif
			</div>

			<div class="row row2">
				<div class="col-sm-6 col-md-6 col-lg-12">
					<h2 class="-mt-05">{{ __('seasons.leagues_contacts_h2') }}</h2>
					@if($league->phone)
					<div class="provider-card__header icon-light">
						<span class="provider-card__icon icon-tel"></span>
						<span class="provider-card__title"><a href="tel:{{ $league->phone }}">{{ preg_replace('/(\+7)(\d{3})(\d{3})(\d{2})(\d{2})/', '$1 ($2) $3-$4-$5', $league->phone) }}</a></span>
					</div>
					@endif
					@if($league->website)
					<div class="provider-card__header icon-light">
						<span class="provider-card__icon icon-site"></span>
						<span class="provider-card__title"><a href="{{ $league->website }}" target="_blank" rel="nofollow">{{ preg_replace('#^https?://(www\.)?|/.*$#', '', $league->website) }}</a></span>
					</div>
					@endif
				</div>

				<div class="col-sm-6 col-md-6 col-lg-12 text-center">
					<div class="social-btns">
						@if($league->vk)
						<a href="{{ $league->vk }}" target="_blank">
							<span class="provider-card__header">
								<span class="provider-card__icon icon-vk"></span>
							</span>
						</a>
						@endif
						@if($league->telegram)
						<a href="{{ $league->telegram }}" target="_blank">
							<span class="provider-card__header">
								<span class="provider-card__icon icon-tg"></span>
							</span>
						</a>
						@endif
						@if($league->max_messenger)
						<a href="{{ $league->max_messenger }}" target="_blank">
							<span class="provider-card__header">
								<span class="provider-card__icon icon-max"></span>
							</span>
						</a>
						@endif
						@if(!$league->phone && !$league->website && !$league->vk && !$league->telegram && !$league->max_messenger)
						<div class="alert alert-error">{{ __('seasons.leagues_no_contacts') }}</div>
						@endif
					</div>
				</div>

				@if($league->organizer)
				<div class="col-12">
					<h2 class="mt-1">{{ __('seasons.leagues_organizer_h2') }}</h2>
					<div class="provider-card__header">
						<span class="provider-card__icon"><img src="{{ $league->organizer->profile_photo_url }}" alt="{{ $league->organizer->first_name }}" style="border-radius:50%;object-fit:cover"></span>
						<span class="provider-card__title"><a href="{{ route('users.show', $league->organizer->id) }}">{{ trim($league->organizer->first_name . ' ' . $league->organizer->last_name) }}</a></span>
					</div>
				</div>
				@endif
			</div>
		</div>
		</div>
		</div>

		<div class="col-lg-8 col-xl-9 order-2 order-lg-2">

		{{-- Нативная кнопка Share --}}
		<div class="native-actions">
			<button type="button" class="btn btn-secondary btn-haptic" id="btn-share-league">{{ __('seasons.btn_share') }}</button>
		</div>

		{{-- Сезоны --}}
		@if($league->seasons->isNotEmpty())
			@foreach($league->seasons as $season)
			<div class="ramka">
				<div class="d-flex between fvc mb-1">
					<h2 class="-mt-05 mb-0">
						<a href="{{ route('seasons.show.slug', [$season->league?->slug ?? 'league', $season->slug]) }}" class="blink">{{ $season->name }}</a>
					</h2>
					@php
						$statusColors = [
							'active' => ['bg' => 'rgba(16,185,129,.15)', 'color' => '#10b981', 'label' => __('seasons.status_active')],
							'completed' => ['bg' => 'rgba(128,128,128,.15)', 'color' => '#6b7280', 'label' => __('seasons.status_completed')],
							'draft' => ['bg' => 'rgba(231,97,47,.15)', 'color' => '#E7612F', 'label' => __('seasons.status_draft')],
						];
						$st = $statusColors[$season->status] ?? $statusColors['draft'];
					@endphp
					<span class="f-13 b-600" style="background:{{ $st['bg'] }}; padding: 0.4rem 1rem; border-radius:1rem;color:{{ $st['color'] }}">
						{{ $st['label'] }}
					</span>
				</div>

				<div class="f-16 mb-1 cd">
					{{ $season->starts_at?->format('d.m.Y') ?? '—' }} — {{ $season->ends_at?->format('d.m.Y') ?? '...' }}
					· {{ __('seasons.rounds_label') }} {{ $season->seasonEvents->count() }}
				</div>

				{{-- Ссылки на турниры сезона --}}
				@php
				$seasonEventLinks = $season->seasonEvents->unique('event_id')->map(function($se) {
					return \App\Models\Event::find($se->event_id);
				})->filter()->values();
				@endphp
				@if($seasonEventLinks->isNotEmpty())
				<div class="mb-1">
					@foreach($seasonEventLinks as $seEvent)
					<a href="{{ route('tournament.public.show', $seEvent) }}?season_id={{ $season->id }}" class="blink f-15 d-inline-block mr-2">🏆 {{ $seEvent->title }}</a>
					@if(auth()->check() && (auth()->user()->role === 'admin' || (int)$seEvent->organizer_id === auth()->id()))
					<a href="{{ route('tournament.setup', $seEvent) }}" class="btn btn-primary btn-sm f-13">⚙️ {{ __('seasons.btn_manage') }}</a>
					@endif
					@endforeach
				</div>
				@endif

				{{-- Кнопка записаться на ближайший тур (только активный сезон) --}}
				@if($season->isActive())
				@php
					$nextSE = $season->seasonEvents
						->filter(fn($se) => $se->event && \Carbon\Carbon::parse($se->event->starts_at)->isFuture())
						->sortBy('round_number')
						->first();
				@endphp
				@if($nextSE && $nextSE->event)
				<div class="mb-2">
					<a href="/events/{{ $nextSE->event_id }}{{ $nextSE->occurrence_id ? '?occurrence=' . $nextSE->occurrence_id : '' }}"
						class="btn f-14" style="padding:.8rem 2rem">
						{{ __('tournaments.register_for_next_tour') }} →
					</a>
					<div class="f-13 cd mt-05">
						{{ __('tournaments.round') }} {{ $nextSE->round_number }}
						@if($nextSE->event->starts_at)
						— {{ \Carbon\Carbon::parse($nextSE->event->starts_at)->format('d.m.Y') }}
						@endif
					</div>
				</div>
				@endif
				@endif

				{{-- Рейтинг топ-5 --}}
				@php $seasonStats = $season->stats->sortByDesc('match_win_rate')->take(5); @endphp
				@if($seasonStats->isNotEmpty())
					<div class="table-scrollable mb-0">
						<div class="table-drag-indicator"></div>
						<table class="table">
							<thead>
								<tr>
									<th style="width:3rem">#</th>
									<th>{{ __('seasons.col_player') }}</th>
									<th class="text-center">{{ __('seasons.col_matches') }}</th>
									<th class="text-center">{{ __('seasons.col_wins') }}</th>
									<th class="text-center">WinRate</th>
								</tr>
							</thead>
							<tbody>
								@foreach($seasonStats as $i => $stat)
								<tr>
									<td>{{ $i + 1 }}</td>
									<td>
										<a href="{{ route('users.show', $stat->user_id) }}" class="blink">
											{{ $stat->user->first_name ?? '' }} {{ $stat->user->last_name ?? '' }}
										</a>
									</td>
									<td class="text-center">{{ $stat->matches_played }}</td>
									<td class="text-center">{{ $stat->matches_won }}</td>
									<td class="text-center"><strong>{{ number_format($stat->match_win_rate, 1) }}%</strong></td>
								</tr>
								@endforeach
							</tbody>
						</table>
					</div>
					<div class="mt-1">
						<a href="{{ route('seasons.show.slug', [$season->league?->slug ?? 'league', $season->slug]) }}" class="blink f-16">{{ __('seasons.full_ranking_link') }} →</a>
					</div>
				@endif
			</div>
			@endforeach
		@else
			<div class="ramka">
				<div class="alert alert-info">{{ __('seasons.leagues_show_no_seasons') }}</div>
			</div>
		@endif

		{{-- Турнирный альбом организатора --}}
		@if(isset($organizerTournamentPhotos) && $organizerTournamentPhotos->isNotEmpty())
		<div class="ramka">
			<h2 class="-mt-05">{{ __('seasons.leagues_tournament_photos_h2') }}</h2>
			<div class="swiper leagueTournamentSwiper">
				<div class="swiper-wrapper">
					@foreach($organizerTournamentPhotos as $photo)
					<div class="swiper-slide">
						<a href="{{ $photo->getUrl() }}" class="fancybox" data-fancybox="league-tournament-gallery">
							<img src="{{ $photo->getUrl('tournament_thumb') }}" alt="" loading="lazy" style="border-radius:.8rem;aspect-ratio:16/9;object-fit:cover;width:100%">
						</a>
					</div>
					@endforeach
				</div>
				<div class="swiper-pagination"></div>
			</div>
		</div>
		@endif

		</div>{{-- /col-lg-8 --}}
		</div>{{-- /row --}}
	</div>

	<x-slot name="script">
	<script src="/assets/fas.js"></script>
	<script>
	@if(isset($organizerTournamentPhotos) && $organizerTournamentPhotos->isNotEmpty())
	new Swiper('.leagueTournamentSwiper', {
		slidesPerView: 1,
		spaceBetween: 16,
		pagination: { el: '.swiper-pagination', clickable: true },
		breakpoints: { 640: { slidesPerView: 2 }, 1024: { slidesPerView: 3 } }
	});
	@endif
	</script>
	<script>
	(function () {
		if (!window.VolleyNative || !window.VolleyNative.isApp) return;
		var btn = document.getElementById('btn-share-league');
		if (!btn) return;
		btn.addEventListener('click', function () {
			window.VolleyNative.share({
				title: @json($league->name ?? ''),
				text: @json(__('seasons.share_text')),
				url: window.location.href
			});
		});
	})();
	</script>
	</x-slot>

</x-voll-layout>
