<?php

namespace App\Http\Resources\Live;

use App\Http\Resources\Competition\LeaguePlayerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveHeadToHeadMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasScore = (bool) $this->has_completed_units;

        return [
            'match_id' => $this->id,
            'competition' => [
                'id' => $this->competition->id,
                'name' => $this->competition->name,
                'type' => $this->competition->type,
                'discipline' => $this->competition->discipline,
                'start_date' => $this->competition->start_date?->toDateString() ?? $this->competition->start_date,
            ],
            'player_1_id' => $this->player_1_id,
            'player_2_id' => $this->player_2_id,
            'player_1' => $this->player1 ? (new LeaguePlayerResource($this->player1))->resolve($request) : null,
            'player_2' => $this->player2 ? (new LeaguePlayerResource($this->player2))->resolve($request) : null,
            'winner_id' => $this->winner_id,
            'result_type' => $hasScore ? 'recorded_units' : 'winner_only',
            'score' => $hasScore ? [
                'player_1' => (int) $this->player_1_score,
                'player_2' => (int) $this->player_2_score,
            ] : null,
            'finished_at' => $this->finished_at,
        ];
    }
}
