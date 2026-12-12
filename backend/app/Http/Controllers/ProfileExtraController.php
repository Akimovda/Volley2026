<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\CountryRules;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileExtraController extends Controller
{
    public function update(Request $request)
    {
        /** @var User $actor */
        $actor = Auth::user();

        // --- Права ---
        $isAdmin = (bool) $actor->can('edit-protected-profile-fields'); // admin
        $isOrganizer = !$isAdmin && $actor->isOrganizer(); // организатор: особые правила для СВОЕЙ анкеты
        $canAdjust = !$isAdmin && (bool) $actor->can('edit-player-levels'); // право править чужие уровни/профиль (флаг can_adjust_rating)

        // --- target (кого редактируем) ---
        $target = $actor;
        $targetId = (int) $request->input('user_id');

        if ($targetId > 0 && $targetId !== (int) $actor->id) {
            if (!($isAdmin || $canAdjust || $isOrganizer)) {
                abort(403);
            }
            $target = User::query()->findOrFail($targetId);
            // организатор/помощник — только с флагом can_adjust_rating (любого игрока) либо своя «пустышка» (RatingAdjustAccess)
            abort_unless($isAdmin || $actor->can('edit-player-levels', $target), 403);
        }

        $isEditingOther = ((int) $target->id !== (int) $actor->id);

        // Своя «пустышка» (аккаунт без входа) — организатор правит как админ: все поля
        $ownPlaceholder = $isEditingOther && $target->isPlaceholderManagedBy($actor);

        $mode = (($isAdmin || $ownPlaceholder) && $isEditingOther) ? 'admin_other'
            : (($canAdjust && $isEditingOther) ? 'organizer_other' : 'self');

        // --- Allowlist входных полей по режимам ---
        $classicAllowed = ['setter', 'outside', 'opposite', 'middle', 'libero'];

        $allowedByMode = [
            'self' => [
                'first_name', 'last_name', 'patronymic',
                'phone', 'phone_masked',
                'birth_date',
                'city_id', 'country_code',
                'classic_level', 'beach_level',
                'gender', 'height_cm', 'hide_age',
                'classic_primary_position', 'classic_extra_positions',
                'beach_mode',
            ],
            // organizer редактирует чужого: только дата/уровни + амплуа/зона
            'organizer_other' => [
                'birth_date',
                'classic_level', 'beach_level', 'classic_rating', 'beach_rating',
                'classic_primary_position', 'classic_extra_positions',
                'beach_mode',
            ],
            // admin редактирует чужого: всё как self
            'admin_other' => [
                'first_name', 'last_name', 'patronymic',
                'phone', 'phone_masked',
                'birth_date',
                'city_id', 'country_code',
                'classic_level', 'beach_level', 'classic_rating', 'beach_rating',
                'gender', 'height_cm', 'hide_age',
                'classic_primary_position', 'classic_extra_positions',
                'beach_mode',
            ],
        ];

        $allowed = $allowedByMode[$mode] ?? $allowedByMode['self'];

        // Блок «Тренер» (не часть allowlist профиля игрока — обрабатывается отдельно после сохранения)
        $trainerPresent = $mode !== 'organizer_other' && $request->boolean('trainer_present');
        $trainerEnabled = $trainerPresent && $request->boolean('trainer.enabled');
        $trainerData    = [];
        if ($trainerEnabled) {
            $trainerData = $request->validate([
                'trainer.specialization'   => ['nullable', 'string', 'max:255'],
                'trainer.bio'              => ['nullable', 'string', 'max:5000'],
                'trainer.experience_years' => ['nullable', 'integer', 'min:0', 'max:80'],
            ])['trainer'] ?? [];
        }

        // ЖЁСТКО выкидываем всё лишнее из request (чтобы подмена формы не работала)
        // Галочки «Рейтинг подтверждён» читаем ДО фильтра allowlist (они не поля профиля; право проверяется при применении)
        $confirmFlags = ['classic' => $request->boolean('classic_rating_confirmed'), 'beach' => $request->boolean('beach_rating_confirmed')];
        $request->replace($request->only(array_merge($allowed, ['user_id'])));

        // =========================
        // 0) Pre-normalize input — только из allowlist
        // =========================
        $normalized = [];

        // Страна — ось правил ФИО/телефона. После завершения анкеты self-пользователь её не меняет.
        $countryLocked = $mode === 'self' && !$isAdmin && !$isOrganizer && !is_null($target->profile_completed_at);
        $country = CountryRules::normalizeCountry(
            (!$countryLocked && in_array('country_code', $allowed, true) && $request->filled('country_code'))
                ? $request->input('country_code')
                : $target->country_code
        );
        if (in_array('country_code', $allowed, true) && !$countryLocked) {
            $normalized['country_code'] = $country;
        }

        foreach (['first_name', 'last_name', 'patronymic'] as $k) {
            if (in_array($k, $allowed, true) && $request->has($k)) {
                $normalized[$k] = CountryRules::usesCyrillicNames($country)
                    ? $this->normalizeCyrName($request->input($k))
                    : CountryRules::normalizeLatinName($request->input($k));
            }
        }

        if (in_array('phone', $allowed, true) && $request->hasAny(['phone', 'phone_masked'])) {
            $rawPhone = $request->input('phone');
            if (empty($rawPhone)) {
                $rawPhone = $request->input('phone_masked');
            }
            $normalized['phone'] = CountryRules::normalizePhone($rawPhone, $country);
        }

        if (!empty($normalized)) {
            $request->merge($normalized);
        }

        // Рейтинг с iPhone/ru-клавиатуры может прийти с запятой («3,00») — приводим к точке до валидации
        foreach (['classic_rating', 'beach_rating'] as $__rk) {
            if ($request->has($__rk) && is_string($request->input($__rk))) {
                $request->merge([$__rk => str_replace(',', '.', trim($request->input($__rk)))]);
            }
        }

        // =========================
        // 1) Validate (по режиму)
        // =========================
        $rules = [];

        $addRuleIfAllowed = function (string $field, array $rule) use (&$rules, $allowed) {
            if (in_array($field, $allowed, true)) {
                $rules[$field] = $rule;
            }
        };

        $addRuleIfAllowed('first_name',   ['nullable', 'string', 'min:2', 'max:255', 'regex:' . CountryRules::nameRegex($country)]);
        $addRuleIfAllowed('last_name',    ['nullable', 'string', 'min:2', 'max:255', 'regex:' . CountryRules::nameRegex($country)]);
        $addRuleIfAllowed('patronymic',   ['nullable', 'string', 'min:2', 'max:255', 'regex:' . CountryRules::nameRegex($country)]);

        $addRuleIfAllowed('phone',        ['nullable', 'string', function ($attr, $value, $fail) use ($country) {
            if (!CountryRules::isValidPhone($value, $country)) {
                $fail(CountryRules::phoneMessage($country));
            }
        }]);
        $addRuleIfAllowed('country_code', ['nullable', 'string', 'in:' . implode(',', CountryRules::supported())]);
        $addRuleIfAllowed('phone_masked', ['nullable', 'string', 'max:50']);

        $addRuleIfAllowed('birth_date',   ['nullable', 'date']);
        $addRuleIfAllowed('city_id',      ['nullable', 'exists:cities,id']);

        $addRuleIfAllowed('classic_level', ['nullable', 'integer', 'in:' . implode(',', level_numbers())]);
        $addRuleIfAllowed('beach_level',   ['nullable', 'integer', 'in:' . implode(',', level_numbers())]);
        // Рейтинг 1.00–7.00 (только organizer_other/admin_other, см. allowlist), шаг 0.01
        $addRuleIfAllowed('classic_rating', ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/']);
        $addRuleIfAllowed('beach_rating',   ['nullable', 'numeric', 'between:1,7', 'regex:/^\d(\.\d{1,2})?$/']);

        $addRuleIfAllowed('gender',       ['nullable', 'in:m,f']);
        $addRuleIfAllowed('height_cm',    ['nullable', 'integer', 'min:40', 'max:230']);
        $addRuleIfAllowed('hide_age',      ['boolean']);

        $addRuleIfAllowed('classic_primary_position', ['nullable', 'in:' . implode(',', $classicAllowed)]);

        // ВАЖНО: массив + элементы массива
        if (in_array('classic_extra_positions', $allowed, true)) {
            $rules['classic_extra_positions'] = ['nullable', 'array'];
            $rules['classic_extra_positions.*'] = ['nullable', 'in:' . implode(',', $classicAllowed)];
        }

        $addRuleIfAllowed('beach_mode', ['nullable', 'in:2,4,universal']);

        $messages = [
            'first_name.regex' => CountryRules::nameMessage($country, 'first'),
            'last_name.regex'  => CountryRules::nameMessage($country, 'last'),
            'patronymic.regex' => CountryRules::nameMessage($country, 'patronym'),
        ];

        $data = $request->validate($rules, $messages);

        // =========================
        // 1.5) Групповая валидация: ФИО + телефон — всё или ничего
        // =========================
        if (!$ownPlaceholder && in_array('last_name', $allowed, true)) {
            $groupFields = ['last_name', 'first_name', 'phone'];
            $groupLabels = [
                'last_name'  => __('profile.cp_lbl_last'),
                'first_name' => __('profile.cp_lbl_first'),
                'phone'      => __('profile.cp_lbl_phone'),
            ];
            $effective = [];
            foreach ($groupFields as $f) {
                $val = array_key_exists($f, $data) ? $data[$f] : ($target->$f ?? null);
                $effective[$f] = !is_null($val) && trim((string) $val) !== '';
            }
            $anyFilled = in_array(true, $effective, true);
            $allFilled = !in_array(false, $effective, true);
            if ($anyFilled && !$allFilled) {
                $errs = [];
                foreach ($groupFields as $f) {
                    if (!$effective[$f]) {
                        $errs[$f] = __('profile.err_group_fill');
                    }
                }
                return back()->withErrors($errs)->withInput();
            }
        }

        // =========================
        // 2) Защита “после заполнения” (только для self, если не admin и не organizer)
        //    Пропускаем если анкета ещё не была явно завершена пользователем
        // =========================
        if ($mode === 'self' && !$isAdmin && !$isOrganizer && !is_null($target->profile_completed_at)) {
            $protected = [
                'first_name', 'last_name', 'patronymic',
                'phone', 'birth_date', 'city_id', 'country_code',
                'classic_level', 'beach_level', 'gender',
            ];

            foreach ($protected as $field) {
                if (array_key_exists($field, $data) && $this->filled($target->$field)) {
                    unset($data[$field]);
                }
            }
        }

        // =========================
        // 2.5) Организатор редактирует себя: нельзя очистить уже заполненные поля
        // =========================
        if ($mode === 'self' && $isOrganizer && !is_null($target->profile_completed_at)) {
            $mustRemainFilled = [
                'first_name', 'last_name', 'patronymic', 'phone',
                'birth_date', 'city_id', 'classic_level', 'beach_level',
            ];
            $errs = [];
            foreach ($mustRemainFilled as $field) {
                if (array_key_exists($field, $data)
                    && !$this->filled($data[$field])
                    && $this->filled($target->$field)
                ) {
                    $errs[$field] = __('profile.err_cannot_empty');
                }
            }
            if (!empty($errs)) {
                return back()->withErrors($errs)->withInput();
            }
        }

        // =========================
        // 3) Возрастного ограничения самоопределения уровней нет (решение 11.12): подросток выбирает любой уровень,
        //    выше «Средний» — «ждёт подтверждения» (PlayerRatingService::applyInput при сохранении).
        // =========================

        // =========================
        // 4) Отделяем “виртуальные” поля от users-таблицы
        // =========================
        $virtualClassicPrimary = $data['classic_primary_position'] ?? null;
        $virtualClassicExtras  = $data['classic_extra_positions'] ?? null;
        $virtualBeachMode      = $data['beach_mode'] ?? null;

        unset(
            $data['classic_primary_position'],
            $data['classic_extra_positions'],
            $data['beach_mode'],
            $data['phone_masked']
        );

        // =========================
        // 5) Save (users + relations)
        // =========================
        if ($trainerPresent) {
            app(\App\Services\TrainerProfileService::class)->applyFromProfile($target, $trainerEnabled, $trainerData);
        }

        DB::transaction(function () use (
            $confirmFlags,
            $actor,
            $target,
            $data,
            $classicAllowed,
            $virtualClassicPrimary,
            $virtualClassicExtras,
            $virtualBeachMode,
            $allowed
        ) {
            // 5.1 users
            $userFill = array_intersect_key($data, array_flip([
                'first_name', 'last_name', 'patronymic',
                'phone', 'birth_date', 'city_id', 'country_code',
                'gender', 'height_cm', 'hide_age',
            ]));

            if (!empty($userFill)) {
                $target->forceFill($userFill);
                $target->save();

            // hide_age только для женщин
            if ($target->gender !== 'f') {
                $target->hide_age = false;
                $target->save();
            }
            }

            // 5.1b Уровни/рейтинг — только через PlayerRatingService (кэш уровня, подтверждение, журнал)
            $other = (int) $actor->id !== (int) $target->id;
            \App\Services\PlayerRatingService::applyInput(
                $target,
                $data,
                $actor,
                $other && \Illuminate\Support\Facades\Gate::forUser($actor)->allows('edit-player-levels', $target),
                false,
                $other ? [] : ['classic' => session('level_test.classic'), 'beach' => session('level_test.beach')]
            );
            if (!$other) {
                session()->forget(['level_test.classic', 'level_test.beach']);
            }
            // Галочка «Рейтинг подтверждён» (только у имеющих право): подтверждение тем же путём, что кнопка (с записью в журнал)
            if ($other) {
                $target->refresh();
                foreach (['classic', 'beach'] as $cd) {
                    if (!empty($confirmFlags[$cd])
                        && \App\Services\RatingAdjustAccess::canConfirm($actor, $target)
                        && \App\Services\PlayerRatingService::organizerVerifiedAt($target, $cd) === null
                        && \App\Services\PlayerRatingService::rating($target, $cd) !== null) {
                        \App\Services\PlayerRatingService::confirm($target, $cd, $actor);
                    }
                }
            }

            // 5.2 Classic positions rebuild
            $canTouchClassicPositions =
                in_array('classic_primary_position', $allowed, true)
                || in_array('classic_extra_positions', $allowed, true);

            if ($canTouchClassicPositions && ($virtualClassicPrimary !== null || is_array($virtualClassicExtras))) {
                $primary = $virtualClassicPrimary;
                $extras = is_array($virtualClassicExtras) ? $virtualClassicExtras : [];

                $extras = array_values(array_unique(array_filter(
                    $extras,
                    fn ($p) => in_array($p, $classicAllowed, true)
                )));

                if (!empty($primary)) {
                    $extras = array_values(array_filter($extras, fn ($p) => $p !== $primary));
                }

                $target->classicPositions()->delete();

                if (!empty($primary) && in_array($primary, $classicAllowed, true)) {
                    $target->classicPositions()->create([
                        'position' => $primary,
                        'is_primary' => true,
                    ]);
                }

                foreach ($extras as $p) {
                    $target->classicPositions()->create([
                        'position' => $p,
                        'is_primary' => false,
                    ]);
                }
            }

            // 5.3 Beach zones rebuild + beach_universal
            $canTouchBeach = in_array('beach_mode', $allowed, true);

            if ($canTouchBeach && !empty($virtualBeachMode)) {
                $target->beachZones()->delete();

                if ($virtualBeachMode === 'universal') {
                    $target->forceFill(['beach_universal' => true])->save();
                    $target->beachZones()->create(['zone' => 2, 'is_primary' => true]);
                    $target->beachZones()->create(['zone' => 4, 'is_primary' => false]);
                } elseif ($virtualBeachMode === '2' || $virtualBeachMode === '4') {
                    $target->forceFill(['beach_universal' => false])->save();
                    $zone = (int) $virtualBeachMode;
                    $target->beachZones()->create(['zone' => $zone, 'is_primary' => true]);
                }
            }
        });

        // Проверка дубля по телефону (только при самостоятельном заполнении)
        $duplicateWarning = null;
        if (!$isEditingOther && isset($data['phone']) && !empty($data['phone'])) {
            $dupe = User::where('phone', $data['phone'])
                ->where('id', '!=', $target->id)
                ->whereNull('merged_into_user_id')
                ->whereNull('deleted_at')
                ->first();
            if ($dupe) {
                $duplicateWarning = $dupe->id;
            }
        }

        if ($ownPlaceholder) {
            return redirect()->route('placeholders.index')->with('status', __('placeholders.saved'));
        }

        // Если пришли со страницы завершения профиля — фиксируем первое заполнение и редиректим
        if ($request->boolean('from_complete')) {
            if (!$isEditingOther) {
                $target->refresh();
                if ($target->isProfileComplete() && is_null($target->profile_completed_at)) {
                    $target->profile_completed_at = now();
                    $target->save();
                }
            }

            $returnTo = (string) $request->input('return_to', '');
            if (empty($returnTo)) {
                $returnTo = (string) $request->session()->pull('profile_return_to', '');
            } else {
                $request->session()->forget('profile_return_to');
            }

            if (!empty($returnTo)) {
                $redirect = redirect($returnTo)
                    ->with('success', __('Профиль обновлён. Попробуйте записаться снова.'));
            } else {
                $redirect = redirect()->route('events.index')
                    ->with('success', __('Профиль заполнен! Добро пожаловать 🏐'));
            }

            if ($duplicateWarning) {
                $redirect = $redirect->with('duplicate_user_id', $duplicateWarning);
            }

            return $redirect;
        }

        $redirect = back()->with('status', __('Профиль обновлён.'));

        if ($duplicateWarning) {
            $redirect = $redirect->with('duplicate_user_id', $duplicateWarning);
        }

        return $redirect;
    }

    private function filled($value): bool
    {
        if (is_null($value)) return false;
        if (is_string($value)) return trim($value) !== '';
        return true;
    }

    // =========================================================
    // Helpers: ФИО
    // =========================================================
    private function normalizeCyrName(?string $value): ?string
    {
        if ($value === null) return null;

        $s = trim($value);
        if ($s === '') return null;

        if (preg_match('/[A-Za-z]/', $s)) {
            $s = $this->translitLatinToCyr($s);
        }

        $s = preg_replace('/\s+/u', ' ', $s);
        $s = preg_replace("/[’]/u", "'", $s);
        $s = preg_replace("/-{2,}/u", "-", $s);

        $s = preg_replace("/[^А-Яа-яЁё \-']/u", '', $s);

        $parts = preg_split("/(\s+|-|')/u", $s, -1, PREG_SPLIT_DELIM_CAPTURE);

        $out = '';
        foreach ($parts as $p) {
            if ($p === '' || $p === ' ' || $p === '-' || $p === "'" || preg_match('/^\s+$/u', $p)) {
                $out .= $p;
                continue;
            }
            $p = mb_strtolower($p, 'UTF-8');
            $out .= mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($p, 1, null, 'UTF-8');
        }

        $out = trim($out);

        return $out === '' ? null : $out;
    }

    private function translitLatinToCyr(string $s): string
    {
        $map = [
            'sch' => 'щ', 'yo' => 'ё', 'zh' => 'ж', 'kh' => 'х', 'ts' => 'ц', 'ch' => 'ч',
            'sh'  => 'ш', 'yu' => 'ю', 'ya' => 'я',
            'a'=>'а','b'=>'б','v'=>'в','g'=>'г','d'=>'д','e'=>'е','z'=>'з','i'=>'и','j'=>'й','k'=>'к',
            'l'=>'л','m'=>'м','n'=>'н','o'=>'о','p'=>'п','r'=>'р','s'=>'с','t'=>'т','u'=>'у','f'=>'ф',
            'h'=>'х','c'=>'к','y'=>'ы','w'=>'в','q'=>'к','x'=>'кс',
        ];

        $lower = strtolower($s); // ASCII достаточно
        $out = '';
        $len = strlen($lower);

        for ($i = 0; $i < $len; $i++) {
            $ch = $lower[$i];

            if ($ch < 'a' || $ch > 'z') {
                $out .= $s[$i];
                continue;
            }

            $tri = substr($lower, $i, 3);
            $bi  = substr($lower, $i, 2);

            if (isset($map[$tri])) { $out .= $map[$tri]; $i += 2; continue; }
            if (isset($map[$bi]))  { $out .= $map[$bi];  $i += 1; continue; }

            $out .= $map[$ch] ?? $ch;
        }

        return $out;
    }

}