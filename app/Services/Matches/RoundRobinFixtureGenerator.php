<?php

namespace App\Services\Matches;

use Illuminate\Validation\ValidationException;

/** Builds deterministic round-robin fixtures and splits canonical rounds when requested. */
class RoundRobinFixtureGenerator
{
    /**
     * @param array<int, int> $playerIds Stable, already ordered Player IDs.
     * @return array<int, array<int, array{player_1_id:int, player_2_id:int}>>
     */
    public function generate(array $playerIds, int $organizationalRounds): array
    {
        $playerIds = array_values(array_unique(array_map('intval', $playerIds)));
        $playerCount = count($playerIds);
        if ($playerCount < 2) {
            throw ValidationException::withMessages([
                'competition_id' => 'At least two approved Players are required to generate League fixtures.',
            ]);
        }

        $canonicalRoundCount = $playerCount % 2 === 0 ? $playerCount - 1 : $playerCount;
        $fixtureCount = intdiv($playerCount * ($playerCount - 1), 2);
        if ($organizationalRounds < $canonicalRoundCount || $organizationalRounds > $fixtureCount) {
            throw ValidationException::withMessages([
                'rounds' => "League rounds must be between {$canonicalRoundCount} and {$fixtureCount} for {$playerCount} approved Players.",
            ]);
        }

        $rotation = $playerIds;
        if ($playerCount % 2 !== 0) {
            $rotation[] = null;
        }

        $slotCount = count($rotation);
        $canonicalRounds = [];
        for ($roundIndex = 0; $roundIndex < $canonicalRoundCount; $roundIndex++) {
            $fixtures = [];
            for ($pairIndex = 0; $pairIndex < intdiv($slotCount, 2); $pairIndex++) {
                $first = $rotation[$pairIndex];
                $second = $rotation[$slotCount - 1 - $pairIndex];
                if ($first === null || $second === null) {
                    continue; // A bye is a rest for that organizational round, not a persisted Match.
                }

                // Alternate pair orientation for a deterministic home/away-like balance.
                $fixtures[] = $roundIndex % 2 === 0
                    ? ['player_1_id' => $first, 'player_2_id' => $second]
                    : ['player_1_id' => $second, 'player_2_id' => $first];
            }
            $canonicalRounds[] = $fixtures;

            // Keep the first player fixed and rotate all remaining slots one place.
            $last = array_pop($rotation);
            array_splice($rotation, 1, 0, [$last]);
        }

        $chunkCounts = array_fill(0, $canonicalRoundCount, 1);
        $extraRounds = $organizationalRounds - $canonicalRoundCount;
        foreach ($canonicalRounds as $index => $fixtures) {
            $additionalCapacity = max(count($fixtures) - 1, 0);
            $allocated = min($additionalCapacity, $extraRounds);
            $chunkCounts[$index] += $allocated;
            $extraRounds -= $allocated;
            if ($extraRounds === 0) {
                break;
            }
        }

        if ($extraRounds !== 0) {
            throw ValidationException::withMessages([
                'rounds' => 'The requested League rounds cannot be split into non-empty fixture rounds.',
            ]);
        }

        $organizational = [];
        foreach ($canonicalRounds as $index => $fixtures) {
            $chunkCount = $chunkCounts[$index];
            $baseSize = intdiv(count($fixtures), $chunkCount);
            $remainder = count($fixtures) % $chunkCount;
            $offset = 0;
            for ($chunkIndex = 0; $chunkIndex < $chunkCount; $chunkIndex++) {
                $size = $baseSize + ($chunkIndex < $remainder ? 1 : 0);
                $organizational[] = array_slice($fixtures, $offset, $size);
                $offset += $size;
            }
        }

        return $organizational;
    }
}
