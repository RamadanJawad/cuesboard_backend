<?php

namespace App\Services\Matches;

class BreakSequenceRules
{
    public function normalize(?string $format): ?string
    {
        return match (strtolower(str_replace([' ', '-'], '_', trim((string) $format)))) {
            'alterante_break', 'alternate_break' => 'alternate',
            'winner_break' => 'winner',
            default => null,
        };
    }

    public function storedFormat(?string $format): ?string
    {
        return match ($this->normalize($format)) {
            'alternate' => 'alternate_break',
            'winner' => 'winner_break',
            default => null,
        };
    }

    public function nextBreaker(?string $format, int $player1Id, int $player2Id, ?int $previousBreakerId, ?int $previousWinnerId): ?int
    {
        return match ($this->normalize($format)) {
            'winner' => $previousWinnerId,
            'alternate' => $previousBreakerId === $player1Id ? $player2Id : $player1Id,
            default => null,
        };
    }
}
