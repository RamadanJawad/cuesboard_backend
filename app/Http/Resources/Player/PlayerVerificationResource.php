<?php

namespace App\Http\Resources\Player;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerVerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'player_id' => $this->id,
            'verified' => $this->verified_at !== null,
            'verified_at' => $this->verified_at,
            'verified_by' => $this->verified_by,
            'unverified_at' => $this->unverified_at,
            'unverified_by' => $this->unverified_by,
        ];
    }
}
