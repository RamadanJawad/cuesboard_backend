<?php

namespace App\Http\Resources\CompetitionInvitation;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitionInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'competition_id' => $this->competition_id,
            'user_id' => $this->user_id,
            'player_id' => $this->user?->player?->id,
            'player' => [
                'name' => $this->user?->player?->full_name ?: $this->user?->name,
                'image' => $this->user?->player?->image,
                'country' => $this->user?->player?->country ? [
                    'id' => $this->user->player->country->id,
                    'name' => $this->user->player->country->name,
                    'iso2' => $this->user->player->country->iso2,
                    'flag_emoji' => $this->user->player->country->flag_emoji,
                ] : null,
                'city' => $this->user?->player?->city,
            ],
            'registration_exists' => (bool) ($this->has_registration ?? false),
            'can_revoke' => ! (bool) ($this->has_registration ?? false),
            'created_at' => $this->created_at,
        ];
    }
}
