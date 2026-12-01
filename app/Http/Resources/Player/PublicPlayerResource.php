<?php

namespace App\Http\Resources\Player;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicPlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $birthdate = $this->birthdate;
        $participationCounts = $this->getAttribute('public_participation_counts') ?? [
            'tournaments' => 0,
            'leagues' => 0,
        ];

        return [
            'id' => $this->id,
            'full_name' => $this->full_name ?: $this->user?->name,
            'image' => $this->image,
            'cover' => $this->cover,
            'city' => $this->city,
            'country' => $this->whenLoaded('country', fn () => $this->country
                ? [
                    'id' => $this->country->id,
                    'name' => $this->country->name,
                    'iso2' => $this->country->iso2,
                    'flag_emoji' => $this->country->flag_emoji,
                ]
                : null),
            'country_code' => $this->whenLoaded('country', fn () => $this->country?->iso2),
            'playing_status' => $this->playing_status,
            'gender' => $this->gender,
            'age' => $birthdate?->age,
            'verified' => $this->verified_at !== null,
            'quote' => $this->quote,
            'disciplines' => $this->selectedDisciplines(),
            'bio' => $this->bio,
            'social_links' => [
                'website' => $this->website,
                'facebook' => $this->facebook,
                'instagram' => $this->instagram,
                'youtube' => $this->youtube,
            ],
            'tournaments' => $participationCounts['tournaments'],
            'leagues' => $participationCounts['leagues'],
            'wins' => null,
            'loses' => null,
            'international_rank' => $this->international_rank,
            'cue_rank' => $this->cue_rank,
            'billiards_ranking' => (int) ($this->billiards_ranking ?? 0),
            'statistics_available' => false,
            'rankings_available' => (int) $this->international_rank > 0 || (int) $this->cue_rank > 0 || (int) $this->billiards_ranking > 0,
            'achievements' => [
                'available' => false,
                'items' => [],
            ],
        ];
    }
}
