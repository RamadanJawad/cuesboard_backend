<?php

namespace App\Http\Resources\Home;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HomePlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $countryCode = strtoupper((string) $this->country?->iso2);

        return [
            'id' => (int) $this->id,
            'name' => $this->full_name ?: $this->user?->name,
            'avatar_url' => $this->image,
            'city' => $this->city,
            'country' => $this->country ? [
                'name' => $this->country->name,
                'iso2' => preg_match('/^[A-Z]{2}$/', $countryCode) ? $countryCode : null,
                'flag_emoji' => $this->country->flag_emoji
            ] : null,
            'international_rank' => (int) $this->international_rank,
            'cue_rank' => (int) $this->cue_rank,
            'billiards_ranking' => (int) ($this->billiards_ranking ?? 0),
            'profile_route' => '/players/'.$this->id,
        ];
    }
}
