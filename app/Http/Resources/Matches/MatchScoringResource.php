<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MatchScoringResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $match = $this['match'];
        $unit = $this['current_unit'];
        $formatUnit = fn ($item, bool $shots = false) => $item ? [
            'id' => $item->id, 'unit_number' => $item->unit_number, 'unit_type' => $item->unit_type,
            'status' => $item->status, 'breaker_player_id' => $item->breaker_player_id,
            'player_1_points' => $item->player_1_points, 'player_2_points' => $item->player_2_points,
            'number_of_units_player_1' => $item->number_of_units_player_1,
            'number_of_units_player_2' => $item->number_of_units_player_2,
            'winner_id' => $item->winner_id, 'win_reason' => $item->win_reason,
            'finish_type' => $item->finish_type,
            'started_at' => $item->started_at, 'finished_at' => $item->finished_at,
            'shots' => $shots ? $item->shots->map(fn ($shot) => [
                'id' => $shot->id, 'player_id' => $shot->player_id, 'shot_number' => $shot->shot_number,
                'visit_number' => $shot->visit_number, 'shot_type' => $shot->shot_type,
                'shot_result' => $shot->shot_result, 'ball_types' => $shot->ball_types,
                'balls_potted' => $shot->balls_potted, 'points_awarded' => $shot->points_awarded,
                'is_foul' => $shot->is_foul,
            ])->values() : null,
        ] : null;
        return [
            'match' => [
                'id' => $match->id, 'competition_id' => $match->competition_id, 'match_number' => $match->match_number,
                'status' => $match->status, 'player_1_id' => $match->player_1_id,
                'player_1' => $match->player1 ? (new MatchPlayerResource($match->player1))->resolve($request) : null,
                'player_2_id' => $match->player_2_id,
                'player_2' => $match->player2 ? (new MatchPlayerResource($match->player2))->resolve($request) : null,
                'player_1_score' => $match->player_1_score, 'player_2_score' => $match->player_2_score,
                'score_revision' => (int) $match->score_revision,
                'winner_id' => $match->winner_id, 'scheduled_at' => $match->scheduled_at,
                'loser_id' => $match->loser_id, 'loser_next_match_number' => $match->loser_next_match_number,
                'started_at' => $match->started_at, 'finished_at' => $match->finished_at,
            ],
            'competition' => [
                'id' => $this['competition']->id, 'name' => $this['competition']->name,
                'game_type' => $this['competition']->game_type, 'discipline' => $this['competition']->discipline,
                'scoring_profile' => $this['scoring_profile'] ?? null,
                'scoring_options' => $this['competition']->scoring_options,
                'win_condition_type' => $this['competition']->win_condition_type,
                'race_to' => $this['competition']->race_to, 'best_of' => $this['competition']->best_of,
                'break_format' => $this['break_format'],
            ],
            'win_condition_type' => $this['win_condition_type'], 'winning_target' => $this['winning_target'],
            'scoring_mode' => $this['scoring_mode'] ?? 'rack_based',
            'scoring_profile' => $this['scoring_profile'] ?? null,
            'maximum_units' => $this['maximum_units'], 'break_format' => $this['break_format'],
            'completed_units_count' => $this['completed_units_count'], 'current_unit_number' => $this['current_unit_number'],
            'match_completed' => $this['match_completed'], 'can_start_match' => $this['can_start_match'],
            'can_start_next_unit' => $this['can_start_next_unit'], 'can_record_shot' => $this['can_record_shot'],
            'can_complete_unit' => $this['can_complete_unit'], 'current_breaker_player_id' => $this['current_breaker_player_id'],
            'next_breaker_player_id' => $this['next_breaker_player_id'], 'current_unit' => $formatUnit($unit, true),
            'history' => collect($this['history'])->map(fn ($item) => $formatUnit($item))->values(),
            'current_player_id' => null, 'current_snooker_break' => null,
            'turn_tracking_supported' => false,
        ];
    }
}
