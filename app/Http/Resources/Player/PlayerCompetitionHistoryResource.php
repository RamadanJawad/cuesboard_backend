<?php

namespace App\Http\Resources\Player;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerCompetitionHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $public = (bool) $this->getAttribute('is_public_history');

        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'cover' => $this->cover,
            'game_type' => $this->game_type,
            'discipline' => $this->discipline,
            'format' => $this->format,
            'season_name' => $this->type === 'league' ? $this->season_name : null,
            'location' => [
                'city' => $this->city,
                'country' => $this->whenLoaded('country', fn () => $this->country ? [
                    'id' => $this->country->id,
                    'name' => $this->country->name,
                    'iso2' => $this->country->iso2,
                    'flag_emoji' => $this->country->flag_emoji,
                ] : null),
            ],
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'timezone' => $this->timezone,
            'status' => $this->status,
            'process_status' => $this->process_status,
            'organizer' => $this->whenLoaded('organizer', fn () => $this->organizer ? [
                'id' => $this->organizer->id,
                'name' => $this->organizer->name,
                'logo' => $this->organizer->logo,
            ] : null),
            'participation_status' => 'approved',
            'registration' => $public ? null : [
                'id' => $this->player_registration_id ? (int) $this->player_registration_id : null,
                'status' => $this->player_registration_status,
                'approved_at' => $this->player_approved_at,
            ],
            'participants_count' => (int) ($this->approved_participants_count ?? 0),
            'total_fixtures' => $this->type === 'league' ? (int) ($this->total_fixtures_count ?? 0) : null,
            'max_players' => $this->max_players,
            'entry_fee' => $this->entry_fee,
            'currency' => $this->currency,
            'matches' => [
                'total' => (int) ($this->player_matches_count ?? 0),
                'completed' => (int) ($this->player_completed_matches_count ?? 0),
                'upcoming_scheduled' => (int) ($this->player_upcoming_matches_count ?? 0),
                'wins' => (int) ($this->player_wins_count ?? 0),
                'losses' => (int) ($this->player_losses_count ?? 0),
            ],
            'standing' => $this->getAttribute('player_standing'),
            'result' => $this->getAttribute('player_result'),
        ];
    }
}
