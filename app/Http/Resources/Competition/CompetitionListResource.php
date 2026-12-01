<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class CompetitionListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                    => $this->id,
            'type'                  => $this->type,
            'name'                  => $this->name,
            'description'           => $this->description ? Str::limit($this->description, 280) : null,
            'cover'                 => $this->cover,
            'is_featured'           => $this->is_featured,
            'status'                => $this->status,
            'process_status'        => $this->process_status,
            'organizer'             => $this->whenLoaded('organizer', fn() => [
                'id'   => $this->organizer?->id,
                'name' => $this->organizer?->name,
                'logo' => $this->organizer?->logo,
            ]),
            'country'               => $this->whenLoaded('country', fn() => $this->country ? [
                'id'         => $this->country->id,
                'name'       => $this->country->name,
                'iso2'       => $this->country->iso2,
                'flag_emoji' => $this->country->flag_emoji,
            ] : null),
            'tags'                  => $this->whenLoaded('tags', fn() => $this->tags->map(fn($tag) => [
                'id'   => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()),
            'city'                  => $this->city,
            'start_date'            => $this->start_date?->toDateString() ?? $this->start_date,
            'end_date'              => $this->end_date?->toDateString() ?? $this->end_date,
            'registration_deadline' => $this->registration_deadline?->toDateString() ?? $this->registration_deadline,
            'game_type'             => $this->game_type,
            'discipline'            => $this->discipline,
            'scoring_profile'       => collect(config('disciplines'))->firstWhere('name', $this->discipline)['scoring_profile'] ?? null,
            'scoring_options'       => $this->scoring_options,
            'format'                => $this->format,
            'win_condition_type'    => $this->win_condition_type,
            'race_to'               => $this->race_to,
            'best_of'               => $this->best_of,
            'rounds'                => $this->rounds,
            'max_players'           => $this->max_players,
            'entry_fee'             => $this->entry_fee,
            'accepted_payment_methods' => $this->enabledPaymentMethods(),
            'prize_pool'            => $this->prize_pool,
            'currency'              => $this->currency,
        ];
    }
}
