<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMatchShotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'match_detail_id' => (int) $this->match_detail_id,
            'player_id' => (int) $this->player_id,
            'player' => $this->player ? [
                'id' => (int) $this->player->id,
                'name' => $this->player->full_name ?: $this->player->user?->name,
                'image' => $this->player->image,
            ] : null,
            'unit' => $this->detail ? [
                'id' => (int) $this->detail->id,
                'unit_number' => (int) $this->detail->unit_number,
                'unit_type' => $this->detail->unit_type,
                'breaker_player_id' => $this->detail->breaker_player_id,
                'player_1_points' => $this->detail->player_1_points,
                'player_2_points' => $this->detail->player_2_points,
                'number_of_units_player_1' => (int) $this->detail->number_of_units_player_1,
                'number_of_units_player_2' => (int) $this->detail->number_of_units_player_2,
                'winner_id' => $this->detail->voided_at ? null : $this->detail->winner_id,
                'finish_type' => $this->detail->voided_at ? null : $this->detail->finish_type,
                'status' => $this->detail->voided_at ? 'voided' : $this->detail->status,
                'win_reason' => $this->detail->win_reason,
            ] : null,
            'shot_number' => (int) $this->shot_number,
            'visit_number' => $this->visit_number,
            'shot_type' => $this->shot_type,
            'shot_result' => $this->shot_result,
            'ball_types' => $this->ball_types,
            'balls_potted' => (int) $this->balls_potted,
            'points_awarded' => (int) $this->points_awarded,
            'is_foul' => (bool) $this->is_foul,
        ];
    }
}
