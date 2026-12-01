<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChallengeDeleted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public int $challengeId) {}

    public function broadcastOn(): array
    {
        return [new Channel("challenge.{$this->challengeId}.scores")];
    }

    public function broadcastAs(): string
    {
        return 'challenge.deleted';
    }

    public function broadcastWith(): array
    {
        return [
            'event_version' => 1,
            'challenge_id' => $this->challengeId,
            'deleted' => true,
        ];
    }
}
