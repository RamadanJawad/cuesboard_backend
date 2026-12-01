<?php

namespace App\Http\Resources\CompetitionInvitation;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvitablePlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->user_id,
            'player_id' => $this->id,
            'name' => $this->full_name ?: $this->user?->name,
            'image' => $this->image,
            'country' => $this->whenLoaded('country', fn () => $this->country ? [
                'id' => $this->country->id,
                'name' => $this->country->name,
                'iso2' => $this->country->iso2,
                'flag_emoji' => $this->country->flag_emoji,
            ] : null),
            'city' => $this->city,
        ];
    }
}
