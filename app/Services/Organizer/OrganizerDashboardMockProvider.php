<?php

namespace App\Services\Organizer;

class OrganizerDashboardMockProvider
{
    public function isEnabled(): bool
    {
        return in_array(config('app.env'), ['local', 'testing'], true);
    }

    /** @return array<int, array<string, mixed>> */
    public function matches(): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        return [
            [
                'id' => 'mock-match-001',
                'competition_id' => 'mock-competition-001',
                'competition_name' => 'Demo Tournament',
                'player_1' => ['id' => 'mock-player-001', 'name' => 'Demo Player One'],
                'player_2' => ['id' => 'mock-player-002', 'name' => 'Demo Player Two'],
                'scheduled_at' => '2026-11-20T18:00:00+00:00',
                'status' => 'scheduled',
                'attention_reason' => null,
                'is_mock' => true,
            ],
            [
                'id' => 'mock-match-002',
                'competition_id' => 'mock-competition-002',
                'competition_name' => 'Demo League',
                'player_1' => ['id' => 'mock-player-003', 'name' => 'Demo Player Three'],
                'player_2' => ['id' => 'mock-player-004', 'name' => 'Demo Player Four'],
                'scheduled_at' => '2026-11-22T17:30:00+00:00',
                'status' => 'scheduled',
                'attention_reason' => 'Demo match awaiting confirmation',
                'is_mock' => true,
            ],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function attentionItems(): array
    {
        if (!$this->isEnabled()) {
            return [];
        }

        return [[
            'id' => 'mock-attention-001',
            'type' => 'match_confirmation',
            'title' => 'Demo match awaiting confirmation',
            'description' => 'Match scheduling is not implemented; this preview has no executable action.',
            'related_entity_type' => 'match',
            'related_entity_id' => 'mock-match-002',
            'priority' => 'low',
            'created_at' => '2026-10-14T12:00:00+00:00',
            'actionable' => false,
            'is_mock' => true,
        ]];
    }
}
