<?php

namespace App\Http\Resources\CompetitionInvitation;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MyCompetitionInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $competition = $this->competition;

        return [
            'invitation_id' => $this->id,
            'competition_id' => $competition->id,
            'competition' => [
                'id' => $competition->id,
                'name' => $competition->name,
                'type' => $competition->type,
                'cover' => $competition->cover,
                'organizer' => $competition->organizer ? [
                    'id' => $competition->organizer->id,
                    'name' => $competition->organizer->name,
                ] : null,
                'start_date' => $competition->start_date?->toDateString(),
                'entry_fee' => $competition->entry_fee,
                'accepted_payment_methods' => $competition->enabledPaymentMethods(),
                'currency' => $competition->currency,
                'registration_start_date' => $competition->registration_start_date?->toDateString(),
                'registration_deadline' => $competition->registration_deadline?->toDateString(),
                'timezone' => $competition->timezone,
                'status' => $competition->status,
                'visibility' => $competition->visibility,
                'process_status' => $competition->process_status,
                'registration_type' => $competition->registration_type,
                'approval_required' => $competition->approval_required,
                'max_players' => $competition->max_players,
                'approved_players_count' => (int) ($competition->approved_players_count ?? 0),
            ],
            'viewer_has_invitation' => true,
            'registration_eligibility' => $this->registration_eligibility,
            'created_at' => $this->created_at,
        ];
    }
}
