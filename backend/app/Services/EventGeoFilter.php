<?php

namespace App\Services;

use App\Models\City;
use App\Models\User;
use App\Support\CountryRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Гео-фильтр ленты /events: страна → город → локация.
 *
 * Параметры запроса: `country` (код ISO или `all`), `city` (id города или `all`), `location` (название, как раньше).
 * Один источник правды для поп-апа фильтра, кнопки с булавкой и запроса ленты.
 *
 * Правила по умолчанию (параметры не заданы): залогиненный — город из профиля (с регионом, как раньше), гость — «Все».
 * Явный выбор запоминается (users.events_filters у залогиненного, localStorage у гостя), «Сброс» возвращает к умолчанию.
 */
class EventGeoFilter
{
    /**
     * @return array{mode:string,city_id:?int,country:?string,region:bool,country_sel:string,city_sel:string}
     *   mode: none (без фильтра) | city | country; region=true — город пользователя с регионом (Москва ↔ область)
     */
    public static function resolve(Request $request, ?User $user): array
    {
        $countryP = strtoupper(trim((string) $request->query('country', '')));
        $cityP = trim((string) $request->query('city', ''));
        $userCityId = (int) ($user?->city_id ?? 0);

        $byCity = function (int $cityId) use ($userCityId): ?array {
            $row = DB::table('cities')->where('id', $cityId)->first(['id', 'country_code']);
            if (!$row) {
                return null;
            }

            return [
                'mode' => 'city', 'city_id' => (int) $row->id, 'country' => (string) $row->country_code,
                'region' => (int) $row->id === $userCityId,
                'country_sel' => strtoupper((string) $row->country_code), 'city_sel' => (string) $row->id,
            ];
        };
        $byCountry = fn (string $c) => ['mode' => 'country', 'city_id' => null, 'country' => $c, 'region' => false, 'country_sel' => $c, 'city_sel' => 'all'];
        $none = ['mode' => 'none', 'city_id' => null, 'country' => null, 'region' => false, 'country_sel' => 'all', 'city_sel' => 'all'];
        $isCode = (bool) preg_match('/^[A-Z]{2}$/', $countryP);

        if (ctype_digit($cityP) && (int) $cityP > 0 && ($r = $byCity((int) $cityP))) {
            return $r;
        }

        if ($cityP === 'all') {
            return $isCode ? $byCountry($countryP) : $none;
        }

        // город не задан: страна, отличная от страны пользователя, — вся страна; иначе город пользователя
        if ($userCityId > 0 && ($userCity = $byCity($userCityId))) {
            return ($isCode && $countryP !== $userCity['country_sel']) ? $byCountry($countryP) : $userCity;
        }

        return $isCode ? $byCountry($countryP) : $none;
    }

    /** Подзапрос id городов, попадающих под выбор (null — без ограничения по городу). */
    public static function cityIdQuery(array $geo): ?\Illuminate\Database\Query\Builder
    {
        if ($geo['mode'] === 'country') {
            return DB::table('cities')->select('id')->where('country_code', $geo['country']);
        }
        if ($geo['mode'] !== 'city') {
            return null;
        }
        $id = (int) $geo['city_id'];
        $scope = $geo['region'] ? City::feedRegionScope($id) : null;

        return DB::table('cities')->select('id')->where(function ($w) use ($id, $scope) {
            $w->where('id', $id);
            if ($scope) {
                [$country, $regions] = $scope;
                $w->orWhere(function ($x) use ($country, $regions) {
                    $x->whereIn('region', $regions)->when($country !== '', fn ($c) => $c->where('country_code', $country));
                });
            }
        });
    }

    /**
     * Дерево для поп-апа: страны с предстоящими мероприятиями (+ страна/город пользователя), у каждой — города,
     * у каждого — локации. В приложении бренда — только мероприятия бренда.
     *
     * @return list<array{code:string,name:string,flag:string,cities:list<array{id:int,name:string,sub:?string,locs:list<string>}>}>
     */
    public static function tree(?User $user): array
    {
        $brand = app(\App\Models\Brand::class);
        $brandId = $brand->is_default ? 0 : (int) $brand->id;
        $locale = app()->getLocale();

        $rows = Cache::remember("events_geo_rows_v1_{$brandId}", 120, function () use ($brandId) {
            $q = DB::table('event_occurrences as eo')
                ->join('events as e', 'e.id', '=', 'eo.event_id')
                ->join('locations as l', 'l.id', '=', DB::raw('COALESCE(eo.location_id, e.location_id)'))
                ->join('cities as c', 'c.id', '=', 'l.city_id')
                ->where('eo.starts_at', '>', now('UTC'))
                ->whereNull('eo.cancelled_at')
                ->where(function ($w) {
                    $w->whereNull('e.is_private')->orWhere('e.is_private', false);
                })
                ->when($brandId > 0, fn ($x) => $x->where('e.brand_id', $brandId))
                ->distinct()
                ->select('c.id as city_id', 'c.name as city_name', 'c.region', 'c.country_code', 'l.name as loc_name');

            return $q->get()->map(fn ($r) => (array) $r)->all();
        });

        $countries = [];
        $addCity = function (string $code, int $id, string $name, ?string $region) use (&$countries) {
            $code = strtoupper($code);
            if ($code === '') {
                return;
            }
            $countries[$code]['cities'][$id] ??= ['id' => $id, 'name' => $name, 'sub' => City::displayRegion($name, $region), 'locs' => []];
        };

        foreach ($rows as $r) {
            $addCity((string) $r['country_code'], (int) $r['city_id'], (string) $r['city_name'], $r['region']);
            $code = strtoupper((string) $r['country_code']);
            if ($code !== '' && ($r['loc_name'] ?? '') !== '') {
                $countries[$code]['cities'][(int) $r['city_id']]['locs'][$r['loc_name']] = $r['loc_name'];
            }
        }

        $userCountry = '';
        if ($user && $user->city_id) {
            $uc = DB::table('cities')->where('id', $user->city_id)->first(['id', 'name', 'region', 'country_code']);
            if ($uc) {
                $userCountry = strtoupper((string) $uc->country_code);
                $addCity($userCountry, (int) $uc->id, (string) $uc->name, $uc->region);
            }
        }

        $out = [];
        foreach ($countries as $code => $data) {
            $cities = array_values($data['cities'] ?? []);
            usort($cities, fn ($a, $b) => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));
            foreach ($cities as &$c) {
                $c['locs'] = array_values($c['locs']);
                sort($c['locs'], SORT_NATURAL | SORT_FLAG_CASE);
            }
            unset($c);
            $out[] = [
                'code' => $code,
                'name' => CountryRules::countryName($code, $locale),
                'flag' => self::flagUrl($code),
                'cities' => $cities,
            ];
        }
        usort($out, function ($a, $b) use ($userCountry) {
            if (($a['code'] === $userCountry) !== ($b['code'] === $userCountry)) {
                return $a['code'] === $userCountry ? -1 : 1;
            }

            return mb_strtolower($a['name']) <=> mb_strtolower($b['name']);
        });

        return $out;
    }

    public static function flagUrl(string $code): string
    {
        $code = strtolower($code);

        return preg_match('/^[a-z]{2}$/', $code) && is_file(public_path("img/flags/{$code}.svg")) ? asset("img/flags/{$code}.svg") : '';
    }
}
