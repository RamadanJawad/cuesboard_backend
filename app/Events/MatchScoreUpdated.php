<?php

namespace App\Events;

use App\Models\Matches\CompetitionMatch;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Queue\SerializesModels;
use Illuminate\Foundation\Events\Dispatchable;

class MatchScoreUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public CompetitionMatch $match,
        public bool $wasLiveAtScoringStart = false,
        public bool $competitionWasPublicAtScoringStart = false,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel("competition.{$this->match->competition_id}.scores")];
    }

    public function broadcastAs(): string
    {
        return 'match.score.updated';
    }

    public function broadcastWhen(): bool
    {
        $match = $this->match->fresh();
        $competition = $match?->competition;

        return $this->wasLiveAtScoringStart
            && $this->competitionWasPublicAtScoringStart
            && in_array($match?->status, ['in_progress', 'completed'], true)
            && $competition?->status === 'published'
            && $competition?->visibility === 'public';
    }

    public function broadcastWith(): array
    {
        $match = $this->match->fresh();

        return [
            'event_version' => 1,
            'competition_id' => (int) $match->competition_id,
            'match_id' => (int) $match->id,
            'score_revision' => (int) $match->score_revision,
            'score' => [
                'player_1' => (int) $match->player_1_score,
                'player_2' => (int) $match->player_2_score,
            ],
            'updated_at' => $match->updated_at?->toISOString(),
        ];
    }
}
