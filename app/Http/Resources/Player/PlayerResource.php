<?php

namespace App\Http\Resources\Player;

use App\Http\Resources\CountryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'full_name' => $this->full_name,
            'country_id' => $this->country_id,
            'country' => $this->country
                ? (new CountryResource($this->country))->resolve()
                : null,
            'city' => $this->city,
            'playing_status' => $this->playing_status,
            'birthdate' => $this->birthdate?->format('Y-m-d'),
            'age' => $this->birthdate?->age,
            'gender' => $this->gender,
            'bio' => $this->bio,
            'quote' => $this->quote,
            'verified' => $this->verified_at !== null,
            'disciplines' => $this->selectedDisciplines(),
            'social_links' => [
                'website' => $this->website,
                'facebook' => $this->facebook,
                'instagram' => $this->instagram,
                'youtube' => $this->youtube,
            ],
            'image' => $this->image,
            'cover' => $this->cover,
            'tournaments' => $this->tournaments ?? 0,
            'leagues' => $this->leagues ?? 0,
            'wins' => $this->wins ?? 0,
            'loses' => $this->loses ?? 0,
            'international_rank' => $this->international_rank ?? 0,
            'cue_rank' => $this->cue_rank ?? 0,
            'billiards_ranking' => (int) ($this->billiards_ranking ?? 0),
        ];
    }
}
