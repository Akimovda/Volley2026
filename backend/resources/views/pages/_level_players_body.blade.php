{{-- Тело страницы «Уровни игроков» (общее для /level_players и всплывающего окна ?embed=1). Нужен $levelScope: 'standard' | 'spb'; $embed=true скрывает блок расчёта коэффициента --}}
			<div class="level-section">
				<div class="tabs-content">
					<div class="tabs">
						<h2 class="tab active" data-tab="classic">{{ __('pages.lp_tab_classic') }}</h2>
						<h2 class="tab" data-tab="beach">{{ __('pages.lp_tab_beach') }}</h2>
						<div class="tab-highlight"></div>
					</div>

					<div class="tab-panes">

						<div class="tab-pane active" id="classic">
										<div class="table-scrollable flex-table">
											<div class="table-drag-indicator"></div>
											<table class="table table-levels">
												<thead>
													<tr>
														<th style="min-width:26rem">{{ __('pages.lp_col_level') }}</th>
														<th>{{ __('pages.lp_col_desc') }}</th>
													</tr>
												</thead>
												<tbody>
													@foreach(level_numbers() as $lvlNum)
														<tr @class(['level-pro' => $lvlNum >= 7])>
															<td><div class="text-center"><strong class="levelmark level-{{ $lvlNum }}" style="{{ level_pill_style($lvlNum, null) }}">{{ $lvlNum }} - {{ level_name($lvlNum, $levelScope) }}</strong></div></td>
															<td>{{ level_tooltip_description($lvlNum, 'classic', $levelScope) ?? __('pages.lp_adult_classic_' . $lvlNum) }}</td>
														</tr>
													@endforeach
													<tr class="level-banned">
														<td>
															<div class="text-center">
																<strong class="text-center">{!! __('pages.lp_lvl_god') !!}</strong>
																<strong class="text-center">{!! __('pages.lp_lvl_ban') !!}</strong>
															</div>
														</td>
														<td>{{ __('pages.lp_adult_classic_god') }}</td>
													</tr>
												</tbody>
											</table>
										</div>
						</div>

						<div class="tab-pane" id="beach">
										<div class="table-scrollable flex-table">
											<div class="table-drag-indicator"></div>
											<table class="table table-levels">
												<thead>
													<tr>
														<th style="min-width:26rem">{{ __('pages.lp_col_level') }}</th>
														<th>{{ __('pages.lp_col_desc') }}</th>
													</tr>
												</thead>
												<tbody>
													@foreach(level_numbers() as $lvlNum)
														<tr @class(['level-pro' => $lvlNum >= 7])>
															<td><div class="text-center"><strong class="levelmark level-{{ $lvlNum }}" style="{{ level_pill_style($lvlNum, null) }}">{{ $lvlNum }} - {{ level_name($lvlNum, $levelScope) }}</strong></div></td>
															<td>{{ level_tooltip_description($lvlNum, 'beach', $levelScope) ?? __('pages.lp_adult_beach_' . $lvlNum) }}</td>
														</tr>
													@endforeach
												</tbody>
											</table>
										</div>
						</div>
					</div>
				</div>


				@unless($embed ?? false)
				<h2>{{ __('pages.lp_calc_h2') }}</h2>

				<p>{!! __('pages.lp_calc_intro') !!}</p>

				<div class="formula-box">
					<h5 class="mt-0">{{ __('pages.lp_formula1_h') }}</h5>
					<p>{{ __('pages.lp_formula1_p') }}</p>
					<p><small>{{ __('pages.lp_formula1_eg') }}</small></p>
					<pre>((4*14) + (5*3) + 6) / 18 = 4.28</pre>
				</div>

				<div class="formula-box">
					<h5 class="mt-0">{{ __('pages.lp_formula2_h') }}</h5>
					<p>{{ __('pages.lp_formula2_p') }}</p>
					<p><small>{{ __('pages.lp_formula2_eg') }}</small></p>
					<pre>((3*10) + (4*5) + ((4*3) - 3)) / 18 = 3.28</pre>
					<p><small>{{ __('pages.lp_formula2_note') }}</small></p>
				</div>
				@endunless

				<p class="mt-1 text-right">{{ __('pages.lp_signoff') }} <strong class="c3">VOLLEY CLUB!</strong></p>
			</div>
