<?php

namespace App\Http\Resources\Live;

use App\Http\Resources\Competition\LeaguePlayerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveMatchDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $competition = $this->competition;

        return [
            'id' => $this->id,
            'competition' => [
                'id' => $competition->id,
                'name' => $competition->name,
                'type' => $competition->type,
                'game_type' => $competition->game_type,
                'discipline' => $competition->discipline,
                'scoring_profile' => collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? null,
                'scoring_options' => $competition->scoring_options,
            ],
            'match_number' => $this->match_number,
            'round_number' => $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'player_1' => $this->player1 ? (new LeaguePlayerResource($this->player1))->resolve($request) : null,
            'player_2' => $this->player2 ? (new LeaguePlayerResource($this->player2))->resolve($request) : null,
            'score' => [
                'player_1' => (int) $this->player_1_score,
                'player_2' => (int) $this->player_2_score,
                'result_type' => (int) $this->recorded_units_count > 0 ? 'recorded_units' : 'none',
            ],
            'win_condition' => [
                'type' => $competition->win_condition_type,
                'race_to' => $competition->race_to,
                'best_of' => $competition->best_of,
            ],
            'break_format' => $competition->break_format,
            'started_at' => $this->started_at,
            'scheduled_at' => $this->scheduled_at,
            'timezone' => $competition->timezone,
            'venue' => $this->venue ? [
                'id' => $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
                'country_code' => $this->validCountryCode($this->venue->country?->iso2),
            ] : null,
            'table_number' => $this->table_number,
            'stream_url' => $competition->stream_url,
            'statistics' => $this->statistics,
            'result' => null,
        ];
    }

    private function validCountryCode(?string $value): ?string
    {
        $code = strtoupper((string) $value);

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}
