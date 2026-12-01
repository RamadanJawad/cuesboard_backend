<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMatchUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'match_id' => (int) $this->match_id,
            'unit_number' => (int) $this->unit_number,
            'unit_type' => $this->unit_type,
            'breaker_player_id' => $this->breaker_player_id,
            'breaker' => $this->breaker ? [
                'id' => $this->breaker->id,
                'name' => $this->breaker->full_name ?: $this->breaker->user?->name,
            ] : null,
            'player_1_points' => $this->player_1_points,
            'player_2_points' => $this->player_2_points,
            'number_of_units_player_1' => (int) $this->number_of_units_player_1,
            'number_of_units_player_2' => (int) $this->number_of_units_player_2,
            'winner_id' => $this->voided_at ? null : $this->winner_id,
            'finish_type' => $this->voided_at ? null : $this->finish_type,
            'winner' => ! $this->voided_at && $this->winner ? [
                'id' => $this->winner->id,
                'name' => $this->winner->full_name ?: $this->winner->user?->name,
            ] : null,
            'status' => $this->voided_at ? 'voided' : $this->status,
            'voided_at' => $this->voided_at,
            'win_reason' => $this->win_reason,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'shot_records_available' => (int) $this->shots_count > 0,
            'shots_count' => (int) $this->shots_count,
        ];
    }
}
