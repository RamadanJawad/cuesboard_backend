<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicLeagueMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'match_number' => $this->match_number,
            'round_number' => $this->round_number,
            'round_type' => $this->round_type,
            'status' => $this->status,
            'player_1' => $this->whenLoaded('player1', fn () => $this->player1
                ? (new LeaguePlayerResource($this->player1))->resolve($request)
                : null),
            'player_2' => $this->whenLoaded('player2', fn () => $this->player2
                ? (new LeaguePlayerResource($this->player2))->resolve($request)
                : null),
            'player_1_score' => $this->player_1_score,
            'player_2_score' => $this->player_2_score,
            'winner_id' => $this->winner_id,
            'scheduled_at' => $this->scheduled_at,
            'venue' => $this->whenLoaded('venue', fn () => $this->venue ? [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ] : null),
            'table_number' => $this->table_number,
        ];
    }
}
