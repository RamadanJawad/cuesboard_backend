<?php

namespace App\Http\Resources\Live;

use App\Http\Resources\Competition\LeaguePlayerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveMatchPreviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $competition = $this->competition;
        $streamUrl = $competition->stream_url;

        return [
            'id' => (int) $this->id,
            'competition_id' => (int) $this->competition_id,
            'match_number' => (int) $this->match_number,
            'round_number' => (int) $this->round_number,
            'round_type' => $this->round_type,
            'bracket_side' => $this->bracket_side,
            'status' => $this->status,
            'player_1' => $this->player1 ? $this->playerSummary($this->player1, $request) : null,
            'player_2' => $this->player2 ? $this->playerSummary($this->player2, $request) : null,
            'score' => $this->player_1_score === null || $this->player_2_score === null ? null : [
                'player_1' => (int) $this->player_1_score,
                'player_2' => (int) $this->player_2_score,
            ],
            'win_condition' => [
                'type' => $competition->win_condition_type,
                'race_to' => $competition->race_to,
                'best_of' => $competition->best_of,
            ],
            'discipline' => $competition->discipline,
            'scoring_profile' => collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? null,
            'scoring_options' => $competition->scoring_options,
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
            'timezone' => $competition->timezone,
            // This is the Competition's configured external URL; it does not assert that the stream is online.
            'stream_url' => $streamUrl,
        ];
    }

    private function playerSummary($player, Request $request): array
    {
        $publicPlayer = (new LeaguePlayerResource($player))->resolve($request);
        $country = $publicPlayer['country'] ?? null;

        return [
            'id' => (int) $publicPlayer['id'],
            'name' => $publicPlayer['name'],
            'image' => $publicPlayer['image'],
            'country_code' => $this->validCountryCode($country['iso2'] ?? null),
            'flag_emoji' => $country['flag_emoji'] ?? null,
        ];
    }

    private function validCountryCode(?string $value): ?string
    {
        $code = strtoupper((string) $value);

        return preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }
}
