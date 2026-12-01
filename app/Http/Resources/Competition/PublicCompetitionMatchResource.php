<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicCompetitionMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasRecordedScore = (bool) $this->has_completed_units;

        return [
            'id' => $this->id,
            'competition_id' => $this->competition_id,
            'match_number' => $this->match_number,
            'round_number' => $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'player_1_id' => $this->player_1_id,
            'player_2_id' => $this->player_2_id,
            'player_1' => $this->whenLoaded('player1', fn () => $this->player1
                ? (new LeaguePlayerResource($this->player1))->resolve($request)
                : null),
            'player_2' => $this->whenLoaded('player2', fn () => $this->player2
                ? (new LeaguePlayerResource($this->player2))->resolve($request)
                : null),
            'player_1_score' => $this->player_1_score,
            'player_2_score' => $this->player_2_score,
            'winner_id' => $this->winner_id,
            'loser_id' => $this->loser_id,
            'result_type' => $this->status !== 'completed'
                ? 'none'
                : ($hasRecordedScore ? 'recorded_units' : 'winner_only'),
            'has_recorded_score' => $hasRecordedScore,
            'scheduled_at' => $this->scheduled_at,
            'timezone' => $this->whenLoaded('competition', fn () => $this->competition?->timezone),
            'venue' => $this->whenLoaded('venue', fn () => $this->venue ? [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ] : null),
            'table_number' => $this->table_number,
            'winner_next_match_number' => $this->winner_next_match_number,
            'loser_next_match_number' => $this->loser_next_match_number,
            'player_1_source_match_id' => $this->player_1_source_match_id,
            'player_1_source_result' => $this->player_1_source_result,
            'player_2_source_match_id' => $this->player_2_source_match_id,
            'player_2_source_result' => $this->player_2_source_result,
        ];
    }
}
