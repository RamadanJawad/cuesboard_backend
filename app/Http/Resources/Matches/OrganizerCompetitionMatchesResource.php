<?php

namespace App\Http\Resources\Matches;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerCompetitionMatchesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'competition' => [
                'id' => $this->id,
                'organizer_id' => $this->organizer_id,
                'type' => $this->type,
                'name' => $this->name,
                'cover' => $this->cover,
                'status' => $this->status,
                'process_status' => $this->process_status,
                'is_match_generated' => (bool) $this->is_match_generated,
                'format' => $this->format,
                'start_date' => $this->start_date?->toDateString() ?? $this->start_date,
                'end_date' => $this->end_date?->toDateString() ?? $this->end_date,
                'timezone' => $this->timezone,
                'win_bracket_current_round' => $this->win_bracket_current_round,
                'lose_bracket_current_round' => $this->lose_bracket_current_round,
            ],
            'matches' => CompetitionMatchResource::collection($this->matches)->resolve($request),
        ];
    }
}
