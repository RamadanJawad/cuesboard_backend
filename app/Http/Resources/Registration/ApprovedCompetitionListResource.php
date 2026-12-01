<?php

namespace App\Http\Resources\Registration;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApprovedCompetitionListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'registration_id' => $this->id,
            'approved_at' => $this->approved_at,
            'competition' => $this->whenLoaded('competition', fn () => $this->competition ? [
                'id' => $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'status' => $this->competition->status,
                'process_status' => $this->competition->process_status,
                'cover' => $this->competition->cover,
                'city' => $this->competition->city,
                'start_date' => $this->competition->start_date?->toDateString(),
                'end_date' => $this->competition->end_date?->toDateString(),
                'game_type' => $this->competition->game_type,
                'discipline' => $this->competition->discipline,
                'format' => $this->competition->format,
                'entry_fee' => $this->competition->entry_fee,
                'prize_pool' => $this->competition->prize_pool,
                'currency' => $this->competition->currency,
                'result' => $this->competition->player_result,
            ] : null),
        ];
    }
}
