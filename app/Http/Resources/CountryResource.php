<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CountryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => data_get($this->resource, 'id'),
            'name' => data_get($this->resource, 'name'),
            'iso2' => data_get($this->resource, 'iso2'),
            'iso3' => data_get($this->resource, 'iso3'),
            'flag_emoji' => data_get($this->resource, 'flag_emoji'),
            'lat' => data_get($this->resource, 'lat'),
            'lang' => data_get($this->resource, 'lang'),
        ];
    }
}
