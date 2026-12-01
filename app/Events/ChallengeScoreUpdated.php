<?php

namespace App\Events;

use App\Models\Challenge;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChallengeScoreUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public int $challengeId) {}

    public function broadcastOn(): array
    {
        return [new Channel("challenge.{$this->challengeId}.scores")];
    }

    public function broadcastAs(): string { return 'challenge.score.updated'; }

    public function broadcastWith(): array
    {
        $challenge = Challenge::query()->find($this->challengeId);
        return [
            'event_version' => 1,
            'challenge_id' => $this->challengeId,
            'score_revision' => (int) ($challenge?->score_revision ?? 0),
            'player_1_score' => (int) ($challenge?->player_1_score ?? 0),
            'player_2_score' => (int) ($challenge?->player_2_score ?? 0),
            'challenge_statuses' => $challenge?->challenge_statuses,
            'winner_id' => $challenge?->winner_id ? (int) $challenge->winner_id : null,
            'current_unit_id' => $challenge?->units()->where('status', 'in_progress')->value('id'),
            'updated_at' => $challenge?->updated_at?->toISOString(),
        ];
    }
}
