<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitionMatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'competition_id' => $this->competition_id,
            'competition' => $this->whenLoaded('competition', fn () => [
                'id' => $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'cover' => $this->competition->cover,
                'city' => $this->competition->city,
                'start_date' => $this->competition->start_date?->toDateString() ?? $this->competition->start_date,
                'end_date' => $this->competition->end_date?->toDateString() ?? $this->competition->end_date,
            ]),
            'match_number' => $this->match_number,
            'round_number' => $this->round_number,
            'round_type' => $this->round_type,
            'status' => $this->status,
            'venue_id' => $this->venue_id,
            'table_number' => $this->table_number,
            'scheduled_at' => $this->scheduled_at,
            // Generated timestamps are planned; starting play replaces started_at with the actual start and clears planned finished_at.
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'player_1_id' => $this->player_1_id,
            'player_1' => $this->whenLoaded('player1', fn () => $this->player1
                ? (new MatchPlayerResource($this->player1))->resolve($request)
                : null),
            'player_2_id' => $this->player_2_id,
            'player_2' => $this->whenLoaded('player2', fn () => $this->player2
                ? (new MatchPlayerResource($this->player2))->resolve($request)
                : null),
            'venue' => $this->whenLoaded('venue', fn () => $this->venue ? [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ] : null),
            'is_player_2_bye' => $this->is_player_2_bye,
            'winner_plays_against_winner_of_match_number' => $this->winner_plays_against_winner_of_match_number,
            'winner_next_match_number' => $this->winner_next_match_number,
            'loser_next_match_number' => $this->loser_next_match_number,
            'bracket_side' => $this->bracket_side,
            'player_1_source_match_id' => $this->player_1_source_match_id,
            'player_1_source_result' => $this->player_1_source_result,
            'player_2_source_match_id' => $this->player_2_source_match_id,
            'player_2_source_result' => $this->player_2_source_result,
            'player_1_score' => $this->player_1_score,
            'player_2_score' => $this->player_2_score,
            'winner_id' => $this->winner_id,
            'loser_id' => $this->loser_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
