<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerMatchListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $hasRecordedUnits = (int) $this->recorded_units_count > 0;
        $winnerOnly = $this->status === 'completed' && $this->winner_id && ! $hasRecordedUnits;
        $resultType = $hasRecordedUnits
            ? 'recorded_units'
            : ($winnerOnly ? 'winner_only' : ($this->status === 'completed' ? 'unresolved' : 'none'));
        $scoreAvailable = $hasRecordedUnits || $this->status === 'in_progress';

        return [
            'id' => (int) $this->id,
            'competition_id' => (int) $this->competition_id,
            'competition' => [
                'id' => (int) $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'cover' => $this->competition->cover,
                'game_type' => $this->competition->game_type,
                'discipline' => $this->competition->discipline,
                'format' => $this->competition->format,
                'process_status' => $this->competition->process_status,
                'timezone' => $this->competition->timezone,
            ],
            'match_number' => (int) $this->match_number,
            'round_number' => (int) $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'is_player_2_bye' => (bool) $this->is_player_2_bye,
            'venue_id' => $this->venue_id,
            'venue' => $this->whenLoaded('venue', fn () => $this->venue ? [
                'id' => (int) $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
            ] : null),
            'table_number' => $this->table_number,
            'scheduled_at' => $this->scheduled_at,
            // For generated ready matches these persisted values are planned slot boundaries.
            // Once scoring begins, started_at is replaced with the actual start time.
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            // This external stream URL is configured on the Competition.
            'stream_url' => $this->competition->stream_url,
            'player_1_id' => $this->player_1_id,
            'player_1' => $this->whenLoaded('player1', fn () => $this->playerSummary($this->player1)),
            'player_2_id' => $this->player_2_id,
            'player_2' => $this->whenLoaded('player2', fn () => $this->playerSummary($this->player2)),
            'player_1_score' => $scoreAvailable ? (int) $this->player_1_score : null,
            'player_2_score' => $scoreAvailable ? (int) $this->player_2_score : null,
            'winner_id' => $this->winner_id,
            'loser_id' => $this->loser_id,
            'result_type' => $resultType,
            'has_recorded_score' => $scoreAvailable,
            'recorded_units_count' => (int) $this->recorded_units_count,
        ];
    }

    private function playerSummary($player): ?array
    {
        if (! $player) {
            return null;
        }

        return [
            'id' => (int) $player->id,
            'full_name' => $player->full_name ?: $player->user?->name,
            'image' => $player->image,
            'city' => $player->city,
            'international_rank' => $player->international_rank ?? 0,
            'cue_rank' => $player->cue_rank ?? 0,
            'billiards_ranking' => (int) ($player->billiards_ranking ?? 0),
        ];
    }
}
