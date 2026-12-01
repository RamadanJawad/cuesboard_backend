<?php

namespace App\Http\Resources\Player;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class PlayerListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'country' => $this->whenLoaded('country', fn () => $this->country ? [
                'id' => $this->country->id,
                'name' => $this->country->name,
                'iso2' => $this->country->iso2,
                'flag_emoji' => $this->country->flag_emoji,
            ] : null),
            'city' => $this->city,
            'playing_status' => $this->playing_status,
            'bio' => $this->bio === null ? null : Str::limit($this->bio, 160),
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
