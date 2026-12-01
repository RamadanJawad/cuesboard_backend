<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CountrySeeder extends Seeder
{
    /**
     * Seed the ISO 3166-1 country and territory reference list.
     *
     * The checked-in snapshot is derived from mledoze/countries
     * (https://github.com/mledoze/countries), licensed under ODbL
     * (https://opendatacommons.org/licenses/odbl/). Kosovo's user-assigned
     * XK code is excluded from this ISO list.
     */
    public function run(): void
    {
        $now = now();
        $countries = require database_path('seeders/data/countries.php');

        $rows = array_map(static fn (array $country): array => [
            ...$country,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $countries);

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('countries')->upsert(
                $chunk,
                ['iso2'],
                ['name', 'iso3', 'flag_emoji', 'lat', 'lang', 'is_active', 'updated_at'],
            );
        }
    }
}
