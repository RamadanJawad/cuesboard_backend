<?php

namespace App\Http\Resources\Matches;

use App\Http\Resources\Competition\LeaguePlayerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMatchDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $competition = $this->competition;
        $hasRecordedUnits = (int) $this->recorded_units_count > 0;
        $winnerOnly = $this->status === 'completed' && $this->winner_id && ! $hasRecordedUnits;
        $resultType = $hasRecordedUnits ? 'recorded_units' : ($winnerOnly ? 'winner_only' : ($this->status === 'completed' ? 'unresolved' : 'none'));
        $competitionPath = $competition->type === 'league' ? '/leagues/' : '/tournaments/';
        $scoreAvailable = $hasRecordedUnits || $this->status === 'in_progress';

        return [
            'id' => (int) $this->id,
            'competition_id' => (int) $this->competition_id,
            'competition' => [
                'id' => (int) $competition->id,
                'type' => $competition->type,
                'name' => $competition->name,
                'public_route' => $competitionPath.$competition->id,
                'game_type' => $competition->game_type,
                'discipline' => $competition->discipline,
                'ruleset' => $competition->ruleset,
                'scoring_profile' => collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? null,
                'scoring_options' => $competition->scoring_options,
            ],
            'match_number' => (int) $this->match_number,
            'round_number' => (int) $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'player_1' => $this->player1 ? (new LeaguePlayerResource($this->player1))->resolve($request) : null,
            'player_2' => $this->player2 ? (new LeaguePlayerResource($this->player2))->resolve($request) : null,
            'score' => $scoreAvailable ? [
                'player_1' => (int) $this->player_1_score,
                'player_2' => (int) $this->player_2_score,
            ] : null,
            'winner_id' => $this->winner_id,
            'winner' => $this->winner ? (new LeaguePlayerResource($this->winner))->resolve($request) : null,
            'loser_id' => $this->loser_id,
            'loser' => $this->loser ? (new LeaguePlayerResource($this->loser))->resolve($request) : null,
            'result_type' => $resultType,
            'win_condition' => [
                'type' => $competition->win_condition_type,
                'race_to' => $competition->race_to,
                'best_of' => $competition->best_of,
            ],
            'break_format' => $competition->break_format,
            'venue' => $this->venue ? [
                'id' => (int) $this->venue->id,
                'name' => $this->venue->name,
                'city' => $this->venue->city,
                'country_code' => $this->validCountryCode($this->venue->country?->iso2),
            ] : null,
            'table_number' => $this->table_number,
            'scheduled_at' => $this->scheduled_at,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'timezone' => $competition->timezone,
            'unit_history' => PublicMatchUnitResource::collection($this->matchDetails)->resolve($request),
            'statistics' => $this->public_statistics,
        ];
    }

    private function validCountryCode(?string $value): ?string
    {
        $code = strtoupper((string) $value);

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}
