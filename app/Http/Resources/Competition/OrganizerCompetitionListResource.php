<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerCompetitionListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'type'        => $this->type,
            'name'        => $this->name,
            'cover'       => $this->cover,
            'status'      => $this->status,
            'visibility'  => $this->visibility,
            'is_featured' => $this->is_featured,
            'season_name' => $this->season_name,
            'country'     => $this->whenLoaded('country', fn() => $this->country ? [
                'id'   => $this->country->id,
                'name' => $this->country->name,
            ] : null),
            'tags'        => $this->whenLoaded('tags', fn() => $this->tags->map(fn($tag) => [
                'id'   => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()),
            'city'        => $this->city,
            'game_type'   => $this->game_type,
            'discipline'  => $this->discipline,
            'scoring_profile' => collect(config('disciplines'))->firstWhere('name', $this->discipline)['scoring_profile'] ?? null,
            'scoring_options' => $this->scoring_options,
            'format'      => $this->format,
            'start_date'  => $this->start_date?->toDateString() ?? $this->start_date,
            'end_date'    => $this->end_date?->toDateString() ?? $this->end_date,
            'max_players' => $this->max_players,
            'entry_fee'   => $this->entry_fee,
            'accepted_payment_methods' => $this->enabledPaymentMethods(),
            'prize_pool'  => $this->prize_pool,
            'currency'    => $this->currency,
            'updated_at'  => $this->updated_at,
        ];
    }
}
