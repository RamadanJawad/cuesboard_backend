<?php

namespace App\Http\Resources\Player;

use App\Http\Resources\Competition\LeaguePlayerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerMatchHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $playerId = (int) $this->getAttribute('history_player_id');
        $playerIsOne = (int) $this->player_1_id === $playerId;
        $opponent = $playerIsOne ? $this->player2 : $this->player1;
        $resultType = $this->status !== 'completed'
            ? 'none'
            : ((bool) $this->has_completed_units ? 'recorded_units' : 'winner_only');
        $playerScore = $playerIsOne ? $this->player_1_score : $this->player_2_score;
        $opponentScore = $playerIsOne ? $this->player_2_score : $this->player_1_score;

        return [
            'id' => (int) $this->id,
            'competition' => [
                'id' => (int) $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'game_type' => $this->competition->game_type,
                'discipline' => $this->competition->discipline,
                'timezone' => $this->competition->timezone,
            ],
            'match_number' => (int) $this->match_number,
            'round_number' => (int) $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'schedule_state' => $this->status === 'waiting_for_players'
                ? 'waiting_for_players'
                : ($this->scheduled_at === null ? 'unscheduled' : 'scheduled'),
            'player_id' => $playerId,
            'opponent_id' => $opponent?->id,
            'opponent' => $opponent ? (new LeaguePlayerResource($opponent))->resolve($request) : null,
            'scheduled_at' => $this->scheduled_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'venue' => $this->whenLoaded('venue', fn () => $this->venue ? [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ] : null),
            'location' => [
                'city' => $this->venue?->city ?: $this->competition->city,
                'country' => $this->competition->country ? [
                    'id' => $this->competition->country->id,
                    'name' => $this->competition->country->name,
                    'iso2' => $this->competition->country->iso2,
                    'flag_emoji' => $this->competition->country->flag_emoji,
                ] : null,
            ],
            'table_number' => $this->table_number,
            'player_score' => $resultType === 'recorded_units' ? (int) $playerScore : null,
            'opponent_score' => $resultType === 'recorded_units' ? (int) $opponentScore : null,
            'winner_id' => $this->winner_id,
            'loser_id' => $this->loser_id,
            'result' => $this->status !== 'completed' || !$this->winner_id
                ? 'unresolved'
                : ((int) $this->winner_id === $playerId ? 'win' : 'loss'),
            'result_type' => $resultType,
            'has_recorded_score' => $resultType === 'recorded_units',
        ];
    }
}
