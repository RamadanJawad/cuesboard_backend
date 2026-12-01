<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeagueStandingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = is_array($this->resource) ? $this->resource : [];

        return [
            'position' => $row['position'],
            'player_id' => $row['player_id'],
            'player' => $row['player'],
            'played' => $row['played'],
            'won' => $row['won'],
            'lost' => $row['lost'],
            'points' => $row['points'],
            'units_won' => $row['units_won'],
            'units_lost' => $row['units_lost'],
            'unit_difference' => $row['unit_difference'],
            'scored_matches' => $row['scored_matches'],
            'unscored_completed_matches' => $row['unscored_completed_matches'],
            'unit_statistics_complete' => $row['unit_statistics_complete'],
        ];
    }
}
