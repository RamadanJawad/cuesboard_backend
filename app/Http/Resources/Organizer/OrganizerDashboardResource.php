<?php

namespace App\Http\Resources\Organizer;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Venue\Venue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->resource;
        /** @var Organizer $organizer */
        $organizer = $data['organizer'];

        return [
            'organizer' => [
                'id' => $organizer->id,
                'name' => $organizer->name,
                'logo' => $organizer->logo,
                'established_at' => $organizer->established_at,
                'competition_count' => $data['statistics']['total_competitions'],
                'country' => $organizer->country ? [
                    'id' => $organizer->country->id,
                    'name' => $organizer->country->name,
                ] : null,
            ],
            'statistics' => $data['statistics'],
            'tournaments' => [
                'total_count' => $data['tournaments']['total_count'],
                'items' => $data['tournaments']['items']->map(fn (Competition $competition) => $this->competitionSummary($competition))->values(),
            ],
            'leagues' => [
                'total_count' => $data['leagues']['total_count'],
                'items' => $data['leagues']['items']->map(fn (Competition $competition) => $this->competitionSummary($competition, true))->values(),
            ],
            'upcoming_competitions' => [
                'total_count' => $data['upcoming_competitions']['total_count'],
                'items' => $data['upcoming_competitions']['items']->map(fn (Competition $competition) => [
                    'id' => $competition->id,
                    'type' => $competition->type,
                    'name' => $competition->name,
                    'cover' => $competition->cover,
                    'start_date' => $competition->start_date?->toDateString(),
                    'end_date' => $competition->end_date?->toDateString(),
                    'status' => $competition->status,
                    'discipline' => $competition->discipline,
                    'location' => [
                        'city' => $competition->city ?: $competition->primaryVenue?->city,
                        'country' => $competition->country?->name,
                        'venue_name' => $competition->primaryVenue?->name,
                    ],
                ])->values(),
            ],
            'join_requests' => [
                'total_count' => $data['join_requests']['total_count'],
                'items' => $data['join_requests']['items']->map(fn (CompetitionRegistration $registration) => [
                    'id' => $registration->id,
                    'competition_id' => $registration->competition_id,
                    'competition_name' => $registration->competition?->name,
                    'competition_type' => $registration->competition?->type,
                    'player_id' => $registration->user?->player?->id,
                    'player_name' => $registration->user?->player?->full_name,
                    'status' => $registration->status,
                    'entry_fee_amount' => $registration->entry_fee_amount,
                    'currency' => $registration->currency,
                    'created_at' => $registration->created_at,
                    'has_payment_proof' => (bool) $registration->payment_proof_exists,
                ])->values(),
            ],
            'matches' => $this->arraySection($data['matches']),
            'players' => [
                'total_count' => $data['players']['total_count'],
                'items' => $data['players']['items']->map(fn (Player $player) => [
                    'id' => $player->id,
                    'name' => $player->full_name,
                    'image' => $player->image,
                    'city' => $player->city,
                    'country' => $player->country?->name,
                    'latest_approved_at' => $player->latest_approved_at,
                ])->values(),
            ],
            'venues' => [
                'total_count' => $data['venues']['total_count'],
                'items' => $data['venues']['items']->map(fn (Venue $venue) => [
                    'id' => $venue->id,
                    'name' => $venue->name,
                    'city' => $venue->city,
                    'country' => $venue->country?->name,
                    'table_count' => $venue->table_count,
                    'is_active' => $venue->is_active,
                ])->values(),
            ],
            'attention_items' => $this->arraySection($data['attention_items']),
            'meta' => $data['meta'],
        ];
    }

    private function competitionSummary(Competition $competition, bool $league = false): array
    {
        $summary = [
            'id' => $competition->id,
            'name' => $competition->name,
            'cover' => $competition->cover,
            'status' => $competition->status,
            'visibility' => $competition->visibility,
            'start_date' => $competition->start_date?->toDateString(),
            'end_date' => $competition->end_date?->toDateString(),
            'game_type' => $competition->game_type,
            'discipline' => $competition->discipline,
            'format' => $competition->format,
            'city' => $competition->city,
            'country' => $competition->country ? [
                'id' => $competition->country->id,
                'name' => $competition->country->name,
            ] : null,
            'max_players' => $competition->max_players,
        ];

        if ($league) {
            $summary['season_name'] = $competition->season_name;
            $summary['rounds'] = $competition->rounds;
            $summary['primary_venue'] = $competition->primaryVenue ? [
                'id' => $competition->primaryVenue->id,
                'name' => $competition->primaryVenue->name,
                'city' => $competition->primaryVenue->city,
            ] : null;
        }

        return $summary;
    }

    /** @param array{total_count: int|null, items: array<int, array<string, mixed>>} $section */
    private function arraySection(array $section): array
    {
        return [
            'total_count' => $section['total_count'],
            'items' => $section['items'],
        ];
    }
}
