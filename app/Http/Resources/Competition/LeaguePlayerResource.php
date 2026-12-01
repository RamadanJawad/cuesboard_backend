<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeaguePlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->full_name ?: $this->user?->name,
            'image' => $this->image,
            'city' => $this->city,
            'country' => $this->whenLoaded('country', fn () => $this->country ? [
                'id' => $this->country->id,
                'name' => $this->country->name,
                'iso2' => $this->country->iso2,
                'flag_emoji' => $this->country->flag_emoji,
            ] : null),
            'international_rank' => $this->international_rank ?? 0,
            'cue_rank' => $this->cue_rank ?? 0,
            'billiards_ranking' => (int) ($this->billiards_ranking ?? 0),
        ];
    }
}
