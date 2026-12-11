<?php
namespace App\Http\Controllers;

use App\Models\VolleyballSchool;
use App\Models\Event;
use App\Models\EventOccurrence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Carbon\CarbonImmutable;

class VolleyballSchoolController extends Controller
{
    // Список запрещённых слов (базовый набор)
    private array $badWords = [
        'хуй','пизда','блядь','ебать','еблан','сука','пиздец','мудак','залупа','хуйня',
        'ёбаный','ёб','нахуй','похуй','пиздёж','ёбать','ёбаный','блять','пездец',
    ];

    private function containsBadWords(string $text): bool
    {
        $lower = mb_strtolower($text);
        foreach ($this->badWords as $word) {
            if (str_contains($lower, $word)) return true;
        }
        return false;
    }

    public function index()
    {
        $schools = VolleyballSchool::query()
            ->where('is_published', true)
            ->with(['organizer:id,first_name,last_name', 'media'])
            ->orderBy('name')
            ->paginate(12);

        return view('volleyball_school.index', compact('schools'));
    }

    public function show(string $slug)
    {
        $school = VolleyballSchool::where('slug', $slug)
            ->where('is_published', true)
            ->with(['organizer:id,first_name,last_name,avatar_media_id', 'media'])
            ->firstOrFail();

        $todayUtc = CarbonImmutable::now('UTC')->startOfDay();

        // Приватные мероприятия школы видят только админ, сам организатор школы и его
        // помощники (staff) — остальным (в т.ч. гостям) они скрыты, как и раньше
        // (кроме тех, кто получил доступ по приватной ссылке — см. ниже).
        $viewer = auth()->user();
        $canSeePrivate = $viewer && (
            $viewer->isAdmin()
            || (int) $viewer->id === (int) $school->organizer_id
            || app(\App\Services\EventVisibilityService::class)
                ->isStaffOfOrganizer((int) $viewer->id, (int) $school->organizer_id)
        );
        // Остальные залогиненные видят приватные события, на которые уже получили доступ по
        // ссылке /e/{token} (event_private_accesses) — как и в ленте /events.
        $accessEventIds = [];
        if (!$canSeePrivate && $viewer && \App\Support\SchemaCache::hasTable('event_private_accesses')) {
            $accessEventIds = DB::table('event_private_accesses')
                ->where('user_id', (int) $viewer->id)
                ->pluck('event_id')
                ->map(fn($v) => (int) $v)
                ->all();
        }
        $publicOnly = fn($w) => $canSeePrivate
            ? $w
            : $w->where(function ($x) use ($accessEventIds) {
                $x->whereNull('is_private')->orWhere('is_private', false);
                if ($accessEventIds) {
                    $x->orWhereIn('id', $accessEventIds);
                }
            });

        // Фильтр по типу/уровню мероприятия — та же логика, что на /events
        $fFormat = trim((string) request('format', ''));
        $levelRaw = request('level');
        $fLevel = ($levelRaw === null || $levelRaw === '') ? null : (int) $levelRaw;
        $filterDirection = $school->direction === 'both' ? '' : $school->direction;

        // Окно — 10 календарных дней подряд (как на /events), а не просто "следующие
        // N мероприятий" — иначе чипы дней с пустыми точками были бы бессмысленны.
        $windowTz = $school->effectiveTimezone();
        $today = CarbonImmutable::now($windowTz)->startOfDay();

        $dateParam = trim((string) request('date', ''));
        $explicitDate = null;
        if ($dateParam !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
            try {
                $explicitDate = CarbonImmutable::createFromFormat('Y-m-d', $dateParam, $windowTz)->startOfDay();
            } catch (\Throwable $e) {
                $explicitDate = null;
            }
        }

        // Есть ли у школы вообще какие-то будущие мероприятия — БЕЗ учёта текущего
        // фильтра/окна дат. Именно от этого зависит, показывать ли блок фильтра
        // по дням (чипы+навигация) — иначе он пропадал бы целиком, если фильтр
        // по типу/уровню (или навигация на 10 дней вперёд) сузил окно до 0 записей.
        $schoolHasAnyUpcomingEvents = false;
        if (\App\Support\SchemaCache::hasTable('event_occurrences')) {
            $schoolHasAnyUpcomingEvents = EventOccurrence::query()
                ->whereHas('event', fn($q) => $q
                    ->where('organizer_id', $school->organizer_id)
                    ->tap($publicOnly)
                )
                ->whereNull('cancelled_at')
                ->where(fn($q) => $q->whereNull('is_cancelled')->orWhere('is_cancelled', false))
                ->where('starts_at', '>=', $todayUtc)
                ->exists();
        }

        $occurrences = collect();
        $windowStart = $today;
        if (\App\Support\SchemaCache::hasTable('event_occurrences')) {
            $baseOccQuery = EventOccurrence::query()
                ->whereHas('event', function ($q) use ($school, $fFormat, $fLevel, $filterDirection, $publicOnly) {
                    $q->where('organizer_id', $school->organizer_id)
                        ->tap($publicOnly);

                    if ($fFormat !== '') {
                        $q->where('format', $fFormat);
                    }

                    \App\Services\EventIndexService::applyLevelFilterVariantB($q, $filterDirection, $fLevel);
                })
                ->whereNull('cancelled_at')
                ->where(fn($q) => $q->whereNull('is_cancelled')->orWhere('is_cancelled', false));

            if ($explicitDate) {
                $windowStart = $explicitDate->lt($today) ? $today : $explicitDate;
            } else {
                $nearestStartsAtUtc = (clone $baseOccQuery)
                    ->where('starts_at', '>=', $todayUtc)
                    ->orderBy('starts_at')
                    ->value('starts_at');
                if ($nearestStartsAtUtc) {
                    $nearestLocalDay = CarbonImmutable::parse($nearestStartsAtUtc, 'UTC')->setTimezone($windowTz)->startOfDay();
                    $windowStart = $nearestLocalDay->lt($today) ? $today : $nearestLocalDay;
                } else {
                    $windowStart = $today;
                }
            }

            $windowEnd = $windowStart->addDays(9)->endOfDay();

            $occurrences = (clone $baseOccQuery)
                ->where('starts_at', '>=', $windowStart->setTimezone('UTC'))
                ->where('starts_at', '<=', $windowEnd->setTimezone('UTC'))
                ->with([
                    'event' => fn($q) => $q->with([
                        'location:id,name,address,city_id',
                        'location.city:id,name',
                        'gameSettings',
                        'media',
                        'organizer:id,first_name,last_name',
                    ]),
                ])
                ->orderBy('starts_at')
                ->get();
        }

        $windowStartDate = $windowStart->format('Y-m-d');

        // Абонементы доступные для продажи
        $subscriptionTemplates = collect();
        if (class_exists(\App\Models\SubscriptionTemplate::class)) {
            $subscriptionTemplates = \App\Models\SubscriptionTemplate::where('organizer_id', $school->organizer_id)
                ->where('is_active', true)
                ->where('sale_enabled', true)
                ->where(function($q) {
                    $q->whereNull('valid_until')->orWhere('valid_until', '>=', now()->toDateString());
                })
                ->get();
        }

        // Турниры школы (для списка на странице — последние 10) и топ-игроки
        // (метрика — OpenSkill Conservative Rating из player_career_stats,
        // та же официальная система, что на /players/rating, а не сырой
        // win-rate. Пул участников — весь период "всё время", без ограничения
        // на последние N турниров.)
        $schoolTournaments = Event::where('organizer_id', $school->organizer_id)
            ->where('format', 'tournament')
            ->whereHas('tournamentStages')
            ->with(['location:id,name', 'tournamentStages' => fn($q) => $q->withCount('matches')])
            ->orderByDesc('starts_at')
            ->limit(10)
            ->get();

        $schoolTopPlayers = collect();
        if ($schoolTournaments->isNotEmpty()) {
            $schoolTopPlayers = $this->buildSchoolTopPlayers($school->organizer_id);
        }

        $occurrenceIdsForLikes = $occurrences->pluck('id')->filter()->unique()->values()->all();
        [$eventLikeCounts, $likedEventIds] = $this->eventLikesData($occurrenceIdsForLikes, (int) (auth()->id() ?? 0));

        return view('volleyball_school.show', compact(
            'school', 'occurrences', 'subscriptionTemplates', 'schoolTournaments', 'schoolTopPlayers',
            'eventLikeCounts', 'likedEventIds', 'windowStartDate', 'windowTz', 'schoolHasAnyUpcomingEvents'
        ));
    }

    /**
     * Счётчики лайков + отметки текущего пользователя для events/_card.blade.php.
     * Ключ — occurrence_id (конкретный тур), а не event_id (серия) — иначе лайк
     * на одной дате повторяющегося мероприятия показывался бы на всех датах.
     */
    private function eventLikesData(array $occurrenceIds, int $userId): array
    {
        if (empty($occurrenceIds) || !\App\Support\SchemaCache::hasTable('event_likes')) {
            return [[], []];
        }

        $counts = DB::table('event_likes')
            ->selectRaw('occurrence_id, count(*) as likes')
            ->whereIn('occurrence_id', $occurrenceIds)
            ->groupBy('occurrence_id')
            ->pluck('likes', 'occurrence_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        $likedOccurrenceIds = [];
        if ($userId > 0) {
            $likedOccurrenceIds = DB::table('event_likes')
                ->where('user_id', $userId)
                ->whereIn('occurrence_id', $occurrenceIds)
                ->pluck('occurrence_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        return [$counts, $likedOccurrenceIds];
    }

    /**
     * Топ-5 игроков школы по OpenSkill Conservative Rating (mu - 3*sigma),
     * среди участников турниров школы за ВСЁ ВРЕМЯ (не последние 10 турниров),
     * с порогом минимум 3 сыгранных матча в турнирах школы (защита от
     * искажения малой выборкой — 1 победа в 1 матче раньше могла обогнать
     * игрока с 9 победами из 10).
     */
    private function buildSchoolTopPlayers(int $organizerId)
    {
        $tournamentEvents = Event::where('organizer_id', $organizerId)
            ->where('format', 'tournament')
            ->whereHas('tournamentStages')
            ->get(['id', 'direction']);

        if ($tournamentEvents->isEmpty()) {
            return collect();
        }

        $eventDirection = $tournamentEvents->pluck('direction', 'id');

        $statsRows = \App\Models\PlayerTournamentStats::whereIn('event_id', $tournamentEvents->pluck('id'))
            ->where('matches_played', '>', 0)
            ->get(['user_id', 'event_id', 'matches_played', 'matches_won']);

        $perUser = [];
        foreach ($statsRows as $row) {
            $perUser[$row->user_id]['played'] = ($perUser[$row->user_id]['played'] ?? 0) + $row->matches_played;
            $perUser[$row->user_id]['won']    = ($perUser[$row->user_id]['won'] ?? 0) + $row->matches_won;
            $dir = $eventDirection[$row->event_id] ?? null;
            if ($dir) {
                $perUser[$row->user_id]['byDirection'][$dir] = ($perUser[$row->user_id]['byDirection'][$dir] ?? 0) + $row->matches_played;
            }
        }

        $minMatches = 3;
        $eligibleUserIds = collect($perUser)
            ->filter(fn($v) => ($v['played'] ?? 0) >= $minMatches)
            ->keys();

        if ($eligibleUserIds->isEmpty()) {
            return collect();
        }

        $careerRowsByUser = \App\Models\PlayerCareerStats::whereIn('user_id', $eligibleUserIds)
            ->whereNotNull('mu')
            ->whereNotNull('sigma')
            ->get(['user_id', 'direction', 'mu', 'sigma'])
            ->groupBy('user_id');

        $users = User::whereIn('id', $eligibleUserIds)->get()->keyBy('id');

        $result = collect();
        foreach ($eligibleUserIds as $uid) {
            $rows = $careerRowsByUser->get($uid, collect());
            if ($rows->isEmpty()) {
                continue;
            }

            $dominantDirection = collect($perUser[$uid]['byDirection'] ?? [])
                ->sortDesc()
                ->keys()
                ->first();

            // публичный рейтинг игрока 1.00–7.00 (из игр), не μ−3σ
            $crOf = fn($row) => (float) ($users->get($uid)?->{$row->direction . '_rating'} ?? \App\Services\RatingScale::toRating((float) $row->mu));

            $row = $rows->firstWhere('direction', $dominantDirection)
                ?? $rows->sortByDesc($crOf)->first();

            $result->push((object) [
                'user_id' => $uid,
                'user'    => $users->get($uid),
                'cr'      => $crOf($row),
                'played'  => $perUser[$uid]['played'],
                'won'     => $perUser[$uid]['won'],
            ]);
        }

        return $result->sortByDesc('cr')->take(5)->values();
    }

    public function create(Request $request)
    {
        $user = $request->user();

        // Не-админ уже имеет школу
        if (!$user->isAdmin()) {
            $existing = VolleyballSchool::where('organizer_id', $user->id)->first();
            if ($existing) {
                return redirect()->route('volleyball_school.edit')
                    ->with('status', __('У вас уже есть страница школы.'));
            }
        }

        $organizers = $user->isAdmin()
            ? User::whereIn('role', ['organizer', 'admin'])->orderBy('first_name')->get()
            : collect();

        $schoolLogos  = $user->getMedia('school_logo')->sortByDesc('created_at')->values();
        $schoolCovers = $user->getMedia('school_cover')->sortByDesc('created_at')->values();

        return view('volleyball_school.create', compact('organizers', 'schoolLogos', 'schoolCovers'));
    }

    public function store(Request $request)
    {
        $user = $request->user();

        $this->normalizeSchoolPhone($request);
        $data = $request->validate([
            'name'           => ['required', 'string', 'max:100'],
            'slug'           => ['required', 'string', 'max:60', 'alpha_dash', 'unique:volleyball_schools,slug'],
            'direction'      => ['required', 'in:classic,beach,both'],
            'description'    => ['nullable', 'string', 'max:5000'],
            'city_id'        => ['nullable', 'integer', 'exists:cities,id'],
            'city_name'      => ['nullable', 'string', 'max:100'],
            'phone'          => ['nullable', 'string', 'max:20', $this->schoolPhoneRule()],
            'email'          => ['nullable', 'email', 'max:100'],
            'website'    => ['nullable', 'url', 'max:200'],
            'vk_url'     => ['nullable', 'url', 'max:200'],
            'tg_url'     => ['nullable', 'url', 'max:200'],
            'max_url'    => ['nullable', 'url', 'max:200'],
            'organizer_id' => ['nullable', 'integer', 'exists:users,id'],
            'logo_media_id'  => ['nullable', 'integer'],
            'cover_media_id' => ['nullable', 'integer'],
            'cover_media_ids'   => ['nullable', 'array', 'max:5'],
            'cover_media_ids.*' => ['integer'],
        ], [
            'slug.alpha_dash' => 'Slug может содержать только латиницу, цифры и дефис.',
            'slug.unique' => 'Этот URL уже занят, выберите другой.',
        ]);

        if ($request->has('cover_gallery_submitted')) {
            $data['cover_media_ids'] = $data['cover_media_ids'] ?? [];
        }

        // Проверка нецензурных слов
        if ($this->containsBadWords($data['name'])) {
            return back()->withInput()->withErrors(['name' => __('Название содержит недопустимые слова.')]);
        }
        if (!empty($data['description']) && $this->containsBadWords(strip_tags($data['description']))) {
            return back()->withInput()->withErrors(['description' => __('Описание содержит недопустимые слова.')]);
        }

        // Организатор
        $organizerId = $user->id;
        if ($user->isAdmin() && !empty($data['organizer_id'])) {
            $organizerId = (int) $data['organizer_id'];
        }

        // Город — сохраняем название для отображения
        $cityName = null;
        if (!empty($data['city_id'])) {
            $city = \App\Models\City::find($data['city_id']);
            $cityName = $city?->name;
        } elseif (!empty($data['city_name'])) {
            $cityName = $data['city_name'];
        }

        $school = VolleyballSchool::create([
            'organizer_id' => $organizerId,
            'slug'         => $data['slug'],
            'name'         => $data['name'],
            'direction'    => $data['direction'],
            'description'  => $data['description'] ?? null,
            'city'         => $cityName,
            'city_id'      => $data['city_id'] ?? null,
            'phone'        => $data['phone'] ?? null,
            'email'        => $data['email'] ?? null,
            'website'      => $data['website'] ?? null,
            'vk_url'       => $data['vk_url'] ?? null,
            'tg_url'       => $data['tg_url'] ?? null,
            'max_url'      => $data['max_url'] ?? null,
            'is_published' => true,
        ]);

        $this->applyLogoAndCover($school, $organizerId, $data);

        $status = '✅ Страница школы создана!';
        if (empty($data['logo_media_id']) && empty($data['cover_media_id'])) {
            $status .= ' Логотип и обложку можно добавить в любой момент в разделе «Мои фотографии».';
        }

        return redirect()->route('volleyball_school.show', $school->slug)->with('status', $status);
    }

    public function edit(Request $request)
    {
        $user = $request->user();
        if ($user->isAdmin() && $request->query('id')) {
            $school = VolleyballSchool::findOrFail($request->query('id'));
        } else {
            $school = VolleyballSchool::where('organizer_id', $user->id)->firstOrFail();
        }

        $organizer = User::find($school->organizer_id);
        $userPhotos     = $organizer?->getMedia('photos')->sortByDesc('created_at') ?? collect();
        $schoolLogos    = $organizer?->getMedia('school_logo')->sortByDesc('created_at') ?? collect();
        $schoolCovers   = $organizer?->getMedia('school_cover')->sortByDesc('created_at') ?? collect();

        $allSchools = $user->isAdmin()
            ? VolleyballSchool::with('organizer:id,first_name,last_name')->orderBy('name')->get()
            : collect();

        return view('volleyball_school.edit', compact('school', 'userPhotos', 'allSchools', 'schoolLogos', 'schoolCovers'));
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $school = $user->isAdmin()
            ? VolleyballSchool::findOrFail($request->input('school_id', 0))
            : VolleyballSchool::where('organizer_id', $user->id)->firstOrFail();

        $this->normalizeSchoolPhone($request);
        $data = $request->validate([
            'school_id'      => ['nullable', 'integer'],
            'name'           => ['required', 'string', 'max:100'],
            'direction'      => ['required', 'in:classic,beach,both'],
            'description'    => ['nullable', 'string', 'max:5000'],
            'city_id'        => ['nullable', 'integer', 'exists:cities,id'],
            'city_name'      => ['nullable', 'string', 'max:100'],
            'phone'          => ['nullable', 'string', 'max:20', $this->schoolPhoneRule()],
            'email'          => ['nullable', 'email', 'max:100'],
            'website'    => ['nullable', 'url', 'max:200'],
            'vk_url'     => ['nullable', 'url', 'max:200'],
            'tg_url'     => ['nullable', 'url', 'max:200'],
            'max_url'    => ['nullable', 'url', 'max:200'],
            'logo_media_id'  => ['nullable', 'integer'],
            'cover_media_id' => ['nullable', 'integer'],
            'cover_media_ids'   => ['nullable', 'array', 'max:5'],
            'cover_media_ids.*' => ['integer'],
            'is_published'   => ['sometimes', 'boolean'],
        ], [
        ]);

        if ($request->has('cover_gallery_submitted')) {
            $data['cover_media_ids'] = $data['cover_media_ids'] ?? [];
        }

        if ($this->containsBadWords($data['name'])) {
            return back()->withInput()->withErrors(['name' => __('Название содержит недопустимые слова.')]);
        }
        if (!empty($data['description']) && $this->containsBadWords(strip_tags($data['description']))) {
            return back()->withInput()->withErrors(['description' => __('Описание содержит недопустимые слова.')]);
        }

        $cityName = $school->city;
        if (!empty($data['city_id'])) {
            $city = \App\Models\City::find($data['city_id']);
            $cityName = $city?->name;
        } elseif (!empty($data['city_name'])) {
            $cityName = $data['city_name'];
        }

        $school->update([
            'name'         => $data['name'],
            'direction'    => $data['direction'],
            'description'  => $data['description'] ?? null,
            'city'         => $cityName,
            'phone'        => $data['phone'] ?? null,
            'email'        => $data['email'] ?? null,
            'website'      => $data['website'] ?? null,
            'vk_url'       => $data['vk_url'] ?? null,
            'tg_url'       => $data['tg_url'] ?? null,
            'max_url'      => $data['max_url'] ?? null,
            'is_published' => (bool)($data['is_published'] ?? false),
        ]);

        $this->applyLogoAndCover($school, $school->organizer_id, $data);

        return redirect()->route('volleyball_school.show', $school->slug)
            ->with('status', __('Страница обновлена!'));
    }

    /**
     * Копирует выбранный логотип/обложку из галереи организатора (коллекции
     * school_logo/school_cover либо обычных photos) в собственные media-коллекции школы.
     */
    private function applyLogoAndCover(VolleyballSchool $school, ?int $organizerId, array $data): void
    {
        $organizer = $organizerId ? User::find($organizerId) : null;
        if (!$organizer) {
            return;
        }

        if (!empty($data['logo_media_id'])) {
            $media = $organizer->getMedia('school_logo')->firstWhere('id', (int)$data['logo_media_id'])
                ?? $organizer->getMedia('photos')->firstWhere('id', (int)$data['logo_media_id']);
            if ($media) {
                $originalPath = storage_path('app/public/' . $media->id . '/' . $media->file_name);
                if (file_exists($originalPath)) {
                    $school->clearMediaCollection('logo');
                    $school->addMedia($originalPath)
                        ->preservingOriginal()
                        ->usingFileName($media->file_name)
                        ->toMediaCollection('logo');
                }
            }
        }

        if (!empty($data['cover_media_id'])) {
            $media = $organizer->getMedia('school_cover')->firstWhere('id', (int)$data['cover_media_id'])
                ?? $organizer->getMedia('photos')->firstWhere('id', (int)$data['cover_media_id']);
            if ($media) {
                $originalPath = storage_path('app/public/' . $media->id . '/' . $media->file_name);
                if (file_exists($originalPath)) {
                    $school->clearMediaCollection('cover');
                    $school->addMedia($originalPath)
                        ->preservingOriginal()
                        ->usingFileName($media->file_name)
                        ->toMediaCollection('cover');
                }
            }
        }

        // Набор обложек для слайд-шоу карточки в списке (index) — только id из
        // school_cover организатора, до 5 штук; порядок = порядок выбора на форме.
        // Первая выбранная становится cover_media_id (используется show.blade.php/setMainCover).
        // Пустой массив (а не null) — организатор осознанно снял все галочки; null — картинка
        // ещё не настраивалась через этот пикер (тогда index.blade.php падает на legacy cover_media_id).
        if (array_key_exists('cover_media_ids', $data)) {
            $ownCoverIds = $organizer->getMedia('school_cover')->pluck('id')->all();
            $validIds = array_values(array_intersect(array_map('intval', $data['cover_media_ids'] ?? []), $ownCoverIds));
            $validIds = array_slice($validIds, 0, 5);
            $school->update([
                'cover_media_ids' => $validIds,
                'cover_media_id'  => $validIds[0] ?? null,
            ]);
        }
    }

    public function destroy(Request $request, VolleyballSchool $school)
    {
        if (!$request->user()->isAdmin()) {
            abort(403);
        }
        $school->clearMediaCollection('logo');
        $school->clearMediaCollection('cover');
        $school->delete();
        return redirect()->route('volleyball_school.index')
            ->with('status', __('Школа «:name» удалена.', ['name' => $school->name]));
    }

    /** Телефон школы: страна — по городу школы, иначе по стране организатора; приводим к E.164. */
    private function normalizeSchoolPhone(Request $request): void
    {
        if (!$request->has('phone')) return;
        $country = null;
        if ($request->filled('city_id')) {
            $country = \App\Models\City::query()->whereKey((int) $request->input('city_id'))->value('country_code');
        }
        $country = \App\Support\CountryRules::normalizeCountry($country ?: optional($request->user())->country_code);
        $request->merge(['phone' => \App\Support\CountryRules::normalizePhone($request->input('phone'), $country)]);
    }

    private function schoolPhoneRule(): \Closure
    {
        return function ($attr, $value, $fail) {
            if (!\App\Support\CountryRules::isValidAnyPhone($value)) {
                $fail(__('profile.err_phone_any'));
            }
        };
    }
}
