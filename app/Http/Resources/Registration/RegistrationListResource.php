<?php

namespace App\Http\Resources\Registration;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'competition_id' => $this->competition_id,
            'user_id' => $this->user_id,
            'player' => $this->whenLoaded('user', fn () => [
                'id' => $this->user?->player?->id,
                'name' => $this->user?->player?->full_name ?: $this->user?->name,
                'image' => $this->user?->player?->image,
                'is_placeholder' => (bool) ($this->user?->is_placeholder || $this->user?->player?->is_placeholder),
                'country' => $this->user?->player?->country ? [
                    'id' => $this->user->player->country->id,
                    'name' => $this->user->player->country->name,
                    'iso2' => $this->user->player->country->iso2,
                    'iso3' => $this->user->player->country->iso3,
                    'flag_emoji' => $this->user->player->country->flag_emoji,
                ] : null,
                'city' => $this->user?->player?->city,
                'international_rank' => (int) ($this->user?->player?->international_rank ?? 0),
                'cue_rank' => (int) ($this->user?->player?->cue_rank ?? 0),
                'billiards_ranking' => (int) ($this->user?->player?->billiards_ranking ?? 0),
            ]),
            'competition' => $this->whenLoaded('competition', fn () => $this->competition ? [
                'id' => $this->competition->id,
                'type' => $this->competition->type,
                'name' => $this->competition->name,
                'cover' => $this->competition->cover,
                'start_date' => $this->competition->start_date?->toDateString(),
                'end_date' => $this->competition->end_date?->toDateString(),
            ] : null),
            'status' => $this->status,
            'registration_source' => $this->registration_source,
            'payment_method' => $this->payment_waived_at !== null
                ? null
                : ($this->payment_method ?? ((float) $this->entry_fee_amount > 0 ? 'online_payment_link' : null)),
            'payment_waived' => $this->payment_waived_at !== null,
            'payment_waived_at' => $this->payment_waived_at,
            'payment_instructions_sent_at' => $this->payment_instructions_sent_at ?? $this->payment_link_prepared_at,
            'payment_rejection_reason' => $this->payment_rejection_reason,
            'created_at' => $this->created_at,
            'approved_at' => $this->approved_at,
            'entry_fee_amount' => $this->entry_fee_amount,
            'currency' => $this->currency,
            'has_payment_proof' => (bool) $this->payment_proof_exists,
            'payment_link_issued_at' => $this->payment_link_prepared_at,
            'payment_link_email_delivered_at' => $this->payment_link_sent_at,
            'payment_link_prepared_at' => $this->payment_link_prepared_at,
            'payment_link_sent_at' => $this->payment_link_sent_at,
        ];
    }
}
