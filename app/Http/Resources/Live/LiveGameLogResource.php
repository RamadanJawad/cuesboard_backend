<?php

namespace App\Http\Resources\Live;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveGameLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'unit_number' => $this->unit_number,
            'unit_type' => $this->unit_type,
            'status' => $this->voided_at ? 'voided' : $this->status,
            'breaker' => $this->breaker ? ['id' => $this->breaker->id, 'name' => $this->breaker->full_name ?: $this->breaker->user?->name] : null,
            'player_1_points' => $this->player_1_points,
            'player_2_points' => $this->player_2_points,
            'winner_id' => $this->voided_at ? null : $this->winner_id,
            'finish_type' => $this->voided_at ? null : $this->finish_type,
            'winner' => ! $this->voided_at && $this->winner ? ['id' => $this->winner->id, 'name' => $this->winner->full_name ?: $this->winner->user?->name] : null,
            'win_reason' => $this->win_reason,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'shots' => $this->shots->map(fn ($shot) => [
                'id' => $shot->id,
                'player_id' => $shot->player_id,
                'shot_number' => $shot->shot_number,
                'visit_number' => $shot->visit_number,
                'shot_type' => $shot->shot_type,
                'shot_result' => $shot->shot_result,
                'ball_types' => $shot->ball_types,
                'balls_potted' => $shot->balls_potted,
                'points_awarded' => $shot->points_awarded,
                'is_foul' => $shot->is_foul,
                'created_at' => $shot->created_at,
            ])->values(),
        ];
    }
}
