<?php

namespace App\Http\Resources\Live;

use App\Services\Live\LiveTournamentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LiveTournamentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $iso2 = strtoupper((string) $this->country?->iso2);

        return [
            'competition_id' => $this->id,
            'featured_live_match_id' => $this->featured_live_match_id ? (int) $this->featured_live_match_id : null,
            'name' => $this->name,
            'type' => $this->type,
            'game_type' => $this->game_type,
            'format' => $this->format,
            'ruleset' => $this->ruleset,
            'public_route' => '/tournaments/'.$this->id,
            // Competition dates are stored as DATE values; no time-of-day is inferred.
            'starts_at' => $this->start_date?->toDateString() ?? $this->start_date,
            'ends_at' => $this->end_date?->toDateString() ?? $this->end_date,
            'timezone' => $this->timezone,
            'participants_count' => (int) $this->participants_count,
            'location' => [
                'city' => $this->city,
                'country_code' => preg_match('/^[A-Z]{2}$/', $iso2) ? $iso2 : null,
            ],
            'discipline' => $this->discipline,
            'organizer' => $this->organizer ? [
                'name' => $this->organizer->name,
                'short_name' => $this->shortName($this->organizer->name),
            ] : null,
            'cover_image_url' => $this->cover,
            'live_matches_count' => (int) $this->live_matches_count,
            'live_matches_preview_limit' => LiveTournamentService::PREVIEW_LIMIT,
            'live_matches' => LiveMatchPreviewResource::collection($this->matches)->resolve($request),
            'has_more_live_matches' => (int) $this->live_matches_count > LiveTournamentService::PREVIEW_LIMIT,
            'live_matches_endpoint' => url('/api/live-tournaments/'.$this->id.'/matches'),
            'live_matches_next_page_url' => (int) $this->live_matches_count > LiveTournamentService::PREVIEW_LIMIT
                ? url('/api/live-tournaments/'.$this->id.'/matches?per_page='.LiveTournamentService::PREVIEW_LIMIT.'&page=2')
                : null,
        ];
    }

    private function shortName(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }
}
