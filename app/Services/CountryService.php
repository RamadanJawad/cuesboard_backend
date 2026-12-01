<?php

namespace App\Services;

use App\Models\Regions\Country;
use Illuminate\Support\Facades\Cache;

class CountryService
{
    public function getActiveCountries(): array
    {
        return Cache::store('file')->remember('countries.active.v3', now()->addDays(30), function () {
            $countries = [];

            foreach (Country::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->cursor(['id', 'name', 'iso2', 'iso3', 'flag_emoji', 'lat', 'lang']) as $country) {
                $countries[] = [
                    'id' => $country->id,
                    'name' => $country->name,
                    'iso2' => $country->iso2,
                    'iso3' => $country->iso3,
                    'flag_emoji' => $country->flag_emoji,
                    'lat' => $country->lat,
                    'lang' => $country->lang,
                ];
            }

            return $countries;
        });
    }
}
