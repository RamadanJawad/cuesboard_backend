<?php

namespace App\Http\Resources\Matches;

use App\Http\Resources\CountryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MatchPlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'full_name' => $this->full_name ?: $this->user?->name,
            'image' => $this->image,
            'city' => $this->city,
            'country' => $this->whenLoaded('country', fn () => $this->country
                ? (new CountryResource($this->country))->resolve($request)
                : null),
            'international_rank' => $this->international_rank ?? 0,
            'cue_rank' => $this->cue_rank ?? 0,
            'billiards_ranking' => (int) ($this->billiards_ranking ?? 0),
        ];
    }
}
