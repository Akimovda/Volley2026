<?php
	
	namespace App\Http\Controllers;
	
	use App\Models\User;
	use App\Models\City;
	use App\Services\ProfileUpdateGuard;
	use Illuminate\Http\Request;
	use Illuminate\Support\Facades\DB;
	use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
	
	final class ProfileCompletionController extends Controller
	{
		use AuthorizesRequests;
		
		/**
			* Показ формы профиля
		*/
		public function show(Request $request)
		{
			// -------------------------------------------------
			// 1. Actor
			// -------------------------------------------------
			$actor = $request->user();
			abort_unless($actor, 403);
			
			// -------------------------------------------------
			// 2. Target
			// -------------------------------------------------
			$targetId = (int) $request->integer('user_id');
			$target   = $actor;
			
			if ($targetId > 0 && $targetId !== $actor->id) {
				// обычный пользователь — нельзя
				if (!$actor->isAdmin() && !$actor->isOrganizer()) {
					return redirect()->route('profile.complete');
				}
				
				$target = User::query()->findOrFail($targetId);
				if (!$actor->isAdmin() && !\Illuminate\Support\Facades\Gate::forUser($actor)->allows('edit-player-levels', $target)) {
					return redirect()->route('profile.complete');
				}
			}
			
			// -------------------------------------------------
			// 3. Mode для Blade (через Guard)
			// -------------------------------------------------
			$mode = ProfileUpdateGuard::viewMode($actor, $target);
			
			if ($mode === null) {
				abort(403);
			}
			
			// -------------------------------------------------
			// 4. required / section / event_id / missing / return_to
			// -------------------------------------------------
			$requiredRaw = (string) $request->query('required', '');
			$section     = (string) $request->query('section', '');
			$eventId     = $request->query('event_id');

			// Контекстное заполнение: missing поля + URL возврата на мероприятие
			$missingRaw = (string) $request->query('missing', '');
			$returnTo   = (string) $request->query('return_to', '');

			$missingKeys = collect(explode(',', $missingRaw))
				->map(fn ($s) => trim((string) $s))
				->filter()
				->unique()
				->values()
				->all();

			// Убираем поля, которые уже заполнены у пользователя — URL-параметр мог устареть после сохранения
			if (!empty($missingKeys)) {
				$missingKeys = array_values(array_filter($missingKeys, function (string $key) use ($target): bool {
					return match ($key) {
						'gender'        => empty($target->gender),
						'birth_date'    => empty($target->birth_date),
						'classic_level' => is_null($target->classic_level),
						'beach_level'   => is_null($target->beach_level),
						'phone'         => empty($target->phone),
						'full_name'     => empty($target->first_name) || empty($target->last_name),
						'patronymic'    => empty($target->patronymic),
						'city'          => empty($target->city_id),
						'height_cm'     => empty($target->height_cm),
						default         => true,
					};
				}));
			}

			if (!empty($returnTo)) {
				$request->session()->put('profile_return_to', $returnTo);
			}

			if (!empty($eventId)) {
				$request->session()->put('pending_event_join', (int) $eventId);
			}

			$required = collect(explode(',', $requiredRaw))
            ->map(fn ($s) => trim((string) $s))
            ->filter()
            ->values();

			if ($required->isEmpty() && $section !== '') {
				$map = config('profile.sections', []);
				$required = collect($map[$section] ?? []);
			}

			$requiredKeys = $required->unique()->values()->all();

			// Форма профиля открывается ВСЕГДА, когда пользователь идёт на неё сам (меню «Редактировать профиль»), — даже если
			// обязательные поля уже заполнены: здесь же правятся уровни, рост, амплуа и всё, что осталось пустым.
			// Раньше (май 2026) здесь стоял редирект «Ваш профиль уже заполнен ✅» на /user/profile — он учитывал только
			// ФИО/телефон/дату рождения/пол/отчество/город и не пускал в форму тех, у кого не указан уровень, рост и т.п.
			// Заполненные поля защищены от изменения на сохранении (ProfileExtraController, блок «Защита после заполнения»),
			// пустые — редактируются.
			$request->session()->put('pending_profile_required', $requiredKeys);
			
			// -------------------------------------------------
			// 5. Города
			// -------------------------------------------------
			$cities = City::query()
            ->whereIn('country_code', ['RU', 'KZ', 'UZ'])
            ->orderBy('country_code')
            ->orderByRaw('region nulls last')
            ->orderBy('name')
            ->get(['id', 'name', 'region', 'country_code']);
			
			// -------------------------------------------------
			// 6. Pending organizer request
			// -------------------------------------------------
			/*
				$hasPendingRequest = DB::table('organizer_requests')
				->where('user_id', $target->id)
				->where('status', 'pending')
				->exists();
			*/
			return view('profile.complete', [
            'actor'             => $actor,
            'target'            => $target,
            'mode'              => $mode,
            'actorId'           => $actor->id,
            'targetId'          => $target->id,
            'requiredKeys'      => $requiredKeys,
            'missingKeys'       => $missingKeys,
            'returnTo'          => $returnTo ?: ($request->session()->get('profile_return_to', '')),
            'eventId'           => $eventId,
            'section'           => $section,
            'cities'            => $cities,
            'canEditProtected'  => ProfileUpdateGuard::isAdmin($actor) || (ProfileUpdateGuard::isOrganizer($actor) && $actor->id === $target->id),
			//     'hasPendingRequest' => $hasPendingRequest,
			]);
		}
		
		/**
			* Сохранение профиля
		*/
		public function update(Request $request)
		{
			// -------------------------------------------------
			// 1. Actor
			// -------------------------------------------------
			$actor = $request->user();
			abort_unless($actor, 403);
			
			// -------------------------------------------------
			// 2. Target (ВАЖНО!)
			// -------------------------------------------------
			$targetId = (int) $request->input('user_id');
			$target = $actor;
			
			if ($targetId > 0 && $targetId !== $actor->id) {
				// доступ к чужому профилю
				$target = User::query()->findOrFail($targetId);
				
				// дополнительная защита (опционально)
				$this->authorize('update', $target);
			}
			
			// -------------------------------------------------
			// 3. Guard
			// -------------------------------------------------
			$result = \App\Services\ProfileUpdateGuard::check(
			$actor,
			$target,
			$request->all()
			);
			
			if (!$result->allowed) {
				return back()->withErrors([
				'profile' => $result->message,
				]);
			}
			
			// -------------------------------------------------
			// 4. Save
			// -------------------------------------------------
			$wasComplete = !is_null($target->profile_completed_at);

			$target->fill(array_diff_key($result->data, array_flip(['classic_level', 'beach_level'])));
			\App\Services\PlayerRatingService::applyInput($target, $result->data, $actor, false, false);

			if ($target->isProfileComplete()) {
				if (is_null($target->profile_completed_at)) {
					$target->profile_completed_at = now();
				}
			} else {
				$target->profile_completed_at = null;
			}

			$isFirstCompletion = !$wasComplete && !is_null($target->profile_completed_at) && $target->id === $actor->id;

			$target->save();

			// -------------------------------------------------
			// 5. Redirect
			// -------------------------------------------------
			$returnTo = (string) $request->input('return_to', '');
			if (empty($returnTo)) {
				$returnTo = (string) $request->session()->pull('profile_return_to', '');
			} else {
				$request->session()->forget('profile_return_to');
			}

			// адрес возврата — только наш (не чужой домен и не служебный адрес)
			$returnTo = (string) \App\Support\LoginRedirect::sanitize($returnTo);

			if ($isFirstCompletion) {
				if (!empty($returnTo)) {
					return redirect($returnTo)
						->with('success', __('Профиль заполнен! Теперь вы можете записаться на мероприятие.'));
				}
				return redirect()->to(\App\Support\LoginRedirect::defaultUrl())
					->with('success', __('Профиль заполнен! Добро пожаловать 🏐'));
			}

			if (!empty($returnTo)) {
				return redirect($returnTo)
					->with('success', __('Профиль обновлён. Попробуйте записаться снова.'));
			}

			return redirect()
				->route('profile.complete', ['user_id' => $target->id])
				->with('success', __('Профиль обновлён.'));
		}
	}	