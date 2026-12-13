<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserDirectoryController extends Controller
{
    public function index(Request $request)
    {
        $viewer = $request->user();
        $isTrusted = Gate::forUser($viewer)->allows('is-trusted');

        // Гость не может фильтровать/искать — форма ему не показывается,
        // но параметры в query-строке всё равно должны игнорироваться сервером.
        $filtersAllowed = (bool) $viewer;

        $q = $filtersAllowed ? trim((string) $request->query('q', '')) : '';
        $cityId = $filtersAllowed ? $request->query('city_id') : null;
        $gender = $filtersAllowed ? $request->query('gender') : null; // m|f
        $classic = $filtersAllowed ? $request->query('classic_level') : null; // старые ссылки (до ползунка)
        $beach = $filtersAllowed ? $request->query('beach_level') : null;
        // Рейтинг: переключатель «Классика / Пляжка» + ползунок (rating_min/rating_max, 1.00–7.00)
        $ratingDir = $request->query('rating_dir') === 'beach' ? 'beach' : 'classic';
        $ratingMin = $ratingMax = null;
        if ($filtersAllowed) {
            foreach (['ratingMin' => 'rating_min', 'ratingMax' => 'rating_max'] as $var => $key) {
                $v = \App\Services\RatingRangeService::parseInput($request->query($key));
                $$var = ($v === false || $v === null || $v === '') ? null : number_format((float) $v, 2, '.', '');
            }
        }
        $ageMin = $filtersAllowed ? $request->query('age_min') : null;
        $ageMax = $filtersAllowed ? $request->query('age_max') : null;

        $users = User::query()
            ->with('city')
            ->whereNotNull('profile_completed_at')
            ->where(function ($q2) {
                $q2->whereNull('is_hidden')->orWhere('is_hidden', false);
            })
            ->when($q !== '', function ($query) use ($q, $isTrusted) {
                $query->where(function ($qq) use ($q, $isTrusted) {
                    $qq->whereRaw(\App\Support\NameSearch::ilike("CONCAT(last_name, ' ', first_name)"), [\App\Support\NameSearch::text("%{$q}%")])
                       ->orWhereRaw(\App\Support\NameSearch::ilike("CONCAT(first_name, ' ', last_name)"), [\App\Support\NameSearch::text("%{$q}%")])
                       ->orWhereRaw(\App\Support\NameSearch::ilike('first_name'), [\App\Support\NameSearch::text("%{$q}%")])
                       ->orWhereRaw(\App\Support\NameSearch::ilike('last_name'), [\App\Support\NameSearch::text("%{$q}%")]);

                    if ($isTrusted) {
                        $qq->orWhere('telegram_username', 'ilike', "%{$q}%");
                    }
                });
            })
            ->when($cityId, fn ($query) => $query->where('city_id', $cityId))
            ->when(in_array($gender, ['m', 'f'], true), fn ($query) => $query->where('gender', $gender))
            ->when($ratingMin !== null || $ratingMax !== null, function ($query) use ($ratingDir, $ratingMin, $ratingMax) {
                $col = $ratingDir . '_rating';
                $query->whereNotNull($col)
                    ->where($col, '>=', $ratingMin ?? '1.00')
                    ->where($col, '<=', $ratingMax ?? '7.00');
            })
            ->when($classic !== null && $classic !== '', fn ($query) => $query->where('classic_level', (int)$classic))
            ->when($beach !== null && $beach !== '', fn ($query) => $query->where('beach_level', (int)$beach))
            ->when($ageMin !== null && $ageMin !== '', function ($query) use ($ageMin) {
                // age >= X  => birth_date <= today - X years
                $query->whereNotNull('birth_date')
                    ->where('birth_date', '<=', now()->subYears((int)$ageMin)->toDateString());
            })
            ->when($ageMax !== null && $ageMax !== '', function ($query) use ($ageMax) {
                // age <= X  => birth_date >= today - X years
                $query->whereNotNull('birth_date')
                    ->where('birth_date', '>=', now()->subYears((int)$ageMax)->toDateString());
            })
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(24)
            ->withQueryString();

        $cities = $filtersAllowed
            ? City::query()
                ->whereIn('id', \App\Models\User::whereNotNull('city_id')->pluck('city_id')->unique())
                ->orderBy('name')
                ->limit(300)
                ->get()
            : collect();

        return view('users.index', [
            'users' => $users,
            'cities' => $cities,
            'canFilter' => $filtersAllowed,

            // фильтры в форму
            'filters' => [
                'q' => $q,
                'city_id' => $cityId,
                'gender' => $gender,
                'classic_level' => $classic,
                'beach_level' => $beach,
                'rating_dir' => ($ratingMin !== null || $ratingMax !== null) ? $ratingDir : null,
                'rating_min' => $ratingMin,
                'rating_max' => $ratingMax,
                'age_min' => $ageMin,
                'age_max' => $ageMax,
            ],
        ]);
    }
}
