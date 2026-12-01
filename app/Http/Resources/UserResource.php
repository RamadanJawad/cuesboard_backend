<?php

namespace App\Http\Resources;

use App\Http\Resources\Player\PlayerResource;
use App\Http\Resources\Organizer\OrganizerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'type' => $this->type,
            'email_verified_at' => $this->email_verified_at,
            'player_profile_complete' => (bool) $this->player_profile_complete,
            'organizer_profile_complete' => (bool) $this->organizer_profile_complete,
            'is_organizer' => (bool) $this->is_organizer,
            'player' => $this->whenLoaded('player', fn () => $this->player
                ? (new PlayerResource($this->player))->resolve()
                : null),
            'organizer' => $this->whenLoaded('organizer', fn () => $this->organizer
                ? (new OrganizerResource($this->organizer))->resolve()
                : null),
        ];
    }
}
