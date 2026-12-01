<?php

namespace App\Http\Resources\Competition;

use App\Http\Resources\CountryResource;
use App\Http\Resources\Venue\VenueResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitionDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organizer_id' => $this->organizer_id,
            'organizer' => $this->whenLoaded('organizer', fn () => [
                'id' => $this->organizer->id,
                'name' => $this->organizer->name,
                'logo' => $this->organizer->logo,
            ]),
            'type' => $this->type,
            'name' => $this->name,
            'description' => $this->description,
            'cover' => $this->cover,
            'country_id' => $this->country_id,
            'country' => $this->whenLoaded('country', fn () => $this->country
                ? (new CountryResource($this->country))->resolve()
                : null),
            'city' => $this->city,
            'visibility' => $this->visibility,
            'status' => $this->status,
            'process_status' => $this->process_status,
            'win_bracket_current_round' => $this->win_bracket_current_round,
            'lose_bracket_current_round' => $this->lose_bracket_current_round,
            'is_featured' => $this->is_featured,
            'game_type' => $this->game_type,
            'discipline' => $this->discipline,
            'scoring_profile' => collect(config('disciplines'))->firstWhere('name', $this->discipline)['scoring_profile'] ?? null,
            'scoring_options' => $this->scoring_options,
            'ruleset' => $this->ruleset,
            'format' => $this->format,
            'win_condition_type' => $this->win_condition_type,
            'race_to' => $this->race_to,
            'best_of' => $this->best_of,
            'rounds' => $this->rounds,
            'points_system' => $this->points_system,
            'handicap' => $this->handicap,
            'division' => $this->division,
            'break_format' => $this->break_format,
            'max_players' => $this->max_players,
            'approved_players_count' => $this->when(
                array_key_exists('approved_players_count', $this->resource->getAttributes()),
                fn () => (int) $this->resource->getAttribute('approved_players_count'),
            ),
            'start_date' => $this->start_date?->toDateString() ?? $this->start_date,
            'end_date' => $this->end_date?->toDateString() ?? $this->end_date,
            'registration_start_date' => $this->registration_start_date?->toDateString() ?? $this->registration_start_date,
            'registration_deadline' => $this->registration_deadline?->toDateString() ?? $this->registration_deadline,
            'timezone' => $this->timezone,
            'check_in_time' => $this->check_in_time,
            'first_match_time' => $this->first_match_time,
            'last_match_time' => $this->last_match_time,
            'checkout_time' => $this->checkout_time,
            'estimated_match_value' => $this->estimated_match_value,
            'estimated_match_type' => $this->estimated_match_type,
            'registration_type' => $this->registration_type,
            'approval_required' => $this->approval_required,
            'viewer_has_invitation' => $this->when(
                array_key_exists('viewer_has_invitation', $this->resource->getAttributes()),
                fn () => (bool) $this->resource->getAttribute('viewer_has_invitation'),
            ),
            'viewer_registration_eligibility' => $this->when(
                array_key_exists('viewer_registration_eligibility', $this->resource->getAttributes()),
                fn () => $this->resource->getAttribute('viewer_registration_eligibility'),
            ),
            'entry_fee' => $this->entry_fee,
            'accepted_payment_methods' => $this->enabledPaymentMethods(),
            'prize_pool' => $this->prize_pool,
            'currency' => $this->currency,
            'prize_notes' => $this->prize_notes,
            'refund_policy' => $this->refund_policy,
            'player_requirements' => $this->player_requirements,
            'rules' => $this->rules,
            'dress_type' => $this->dress_type,
            'welcome_message' => $this->welcome_message,
            'contact_email' => $this->contact_email,
            'whatsapp' => $this->whatsapp,
            'support_contact' => $this->support_contact,
            'stream_url' => $this->stream_url,
            'social_links' => $this->social_links,
            'season_name' => $this->season_name,
            'match_days' => $this->match_days,
            'match_frequency' => $this->match_frequency,
            'break_weeks' => $this->break_weeks,
            'primary_venue_id' => $this->primary_venue_id,
            'primary_venue' => $this->whenLoaded('primaryVenue', fn () => $this->primaryVenue
                ? (new VenueResource($this->primaryVenue))->resolve()
                : null),
            'venues' => $this->whenLoaded('venues', fn () => VenueResource::collection($this->venues)->resolve()),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'slug' => $tag->slug,
            ])->values()->all()),
            'documents' => $this->whenLoaded('documents', fn () => CompetitionDocumentResource::collection($this->documents)->resolve()),
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
