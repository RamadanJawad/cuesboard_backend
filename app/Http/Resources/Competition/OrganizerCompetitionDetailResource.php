<?php

namespace App\Http\Resources\Competition;


/**
 * Organizer-only detail response. Keep organizer-only relationships and fields
 * in this resource so they are never exposed by the public detail endpoint.
 */
class OrganizerCompetitionDetailResource extends CompetitionDetailResource
{
    public function toArray(\Illuminate\Http\Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'subscription_id' => $this->subscription_id,
            'is_match_generated' => (bool) $this->is_match_generated,
            'has_started' => (bool) $this->has_started,
            'registration_open' => (bool) $this->registration_open,
            'can_generate_fixtures' => (bool) $this->can_generate_fixtures,
            'eligible_approved_players_count' => (int) $this->eligible_approved_players_count,
            'expected_fixture_round_count' => $this->expected_fixture_round_count === null
                ? null
                : (int) $this->expected_fixture_round_count,
            'expected_fixture_match_count' => $this->expected_fixture_match_count === null
                ? null
                : (int) $this->expected_fixture_match_count,
            'generated_round_count' => (int) $this->generated_round_count,
            'generated_match_count' => (int) $this->generated_match_count,
            'registration_status_counts' => [
                'pending' => (int) ($this->pending_registrations_count ?? 0),
                'payment_link_sent' => (int) ($this->payment_link_sent_registrations_count ?? 0),
                'payment_under_review' => (int) ($this->payment_under_review_registrations_count ?? 0),
                'approved' => (int) ($this->approved_registrations_count ?? 0),
                'rejected' => (int) ($this->rejected_registrations_count ?? 0),
                'payment_rejected' => (int) ($this->payment_rejected_registrations_count ?? 0),
            ],
        ]);
    }
}
