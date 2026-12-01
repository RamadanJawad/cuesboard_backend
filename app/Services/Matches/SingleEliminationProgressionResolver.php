<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use Illuminate\Validation\ValidationException;

/**
 * Resolves deterministic match-number progression for a single-elimination bracket.
 * The first generated round supplies its destination match numbers. Later round numbers
 * are allocated in match-number order from the highest number already defined by that
 * initial bracket, so winner completion order cannot affect the bracket.
 */
class SingleEliminationProgressionResolver
{
    /**
     * Validate the frontend-defined opening round before any matches are persisted.
     * Later rounds are derived by the backend and never need client progression data.
     *
     * @param array<int, array<string, mixed>> $matches
     */
    public function validateOpeningRound(array $matches): void
    {
        if ($matches === []) {
            return;
        }

        $openingRound = min(array_map(fn (array $match): int => (int) $match['round_number'], $matches));
        $openingMatches = collect($matches)
            ->filter(fn (array $match): bool => (int) $match['round_number'] === $openingRound)
            ->map(fn (array $match, int $index): array => ['index' => $index, 'match' => $match])
            ->values();

        // A bracket consisting of only its Final has no destination round.
        if ($openingMatches->count() === 1 && $openingMatches->first()['match']['round_type'] === 'final') {
            return;
        }

        $sourcesByDestination = [];
        foreach ($openingMatches as $openingMatch) {
            $index = $openingMatch['index'];
            $match = $openingMatch['match'];
            $destination = $match['winner_next_match_number'] ?? null;
            if ($destination === null) {
                throw ValidationException::withMessages([
                    "matches.{$index}.winner_next_match_number" => 'Every non-final opening-round match must define winner_next_match_number.',
                ]);
            }

            if ((int) $destination === (int) $match['match_number']) {
                throw ValidationException::withMessages([
                    "matches.{$index}.winner_next_match_number" => 'A match cannot advance to itself.',
                ]);
            }

            $sourcesByDestination[(int) $destination][] = [
                'index' => $index,
                'match' => $match,
            ];
        }

        foreach ($sourcesByDestination as $destination => $sources) {
            if (count($sources) !== 2) {
                foreach ($sources as $source) {
                    throw ValidationException::withMessages([
                        "matches.{$source['index']}.winner_next_match_number" => "Opening-round destination {$destination} must receive exactly two match winners.",
                    ]);
                }
            }

            foreach ($sources as $position => $source) {
                $opponent = $sources[1 - $position];
                $opponentNumber = $source['match']['winner_plays_against_winner_of_match_number'] ?? null;
                if ($opponentNumber !== null && (int) $opponentNumber !== (int) $opponent['match']['match_number']) {
                    throw ValidationException::withMessages([
                        "matches.{$source['index']}.winner_plays_against_winner_of_match_number" => 'The paired match must be the other opening-round match feeding the same destination.',
                    ]);
                }
            }
        }
    }

    /**
     * @return array{
     *     destination_match_number: int,
     *     source_opponent_match_number: ?int,
     *     destination_opponent_match_number: ?int,
     *     destination_winner_next_match_number: ?int
     * }
     */
    public function forWinner(Competition $competition, CompetitionMatch $sourceMatch): array
    {
        $firstRoundNumber = (int) $competition->matches()->min('round_number');
        $firstRound = $competition->matches()
            ->where('round_number', $firstRoundNumber)
            ->orderBy('match_number')
            ->get(['id', 'match_number', 'round_number', 'winner_next_match_number', 'winner_plays_against_winner_of_match_number']);

        if ($firstRound->isEmpty()) {
            $this->cannotResolve('The initial single-elimination bracket matches are missing.');
        }

        if ($sourceMatch->round_number < $firstRoundNumber) {
            $this->cannotResolve('The source match round is outside the generated bracket structure.');
        }

        $layers = [$firstRoundNumber => $firstRound->pluck('match_number')->map(fn ($number) => (int) $number)->sort()->values()->all()];
        $nextLayer = [];
        $incomingCounts = [];
        $destinationBySource = [];
        $sourcesByDestination = [];
        $sourceOpponentByMatch = [];

        foreach ($firstRound as $firstMatch) {
            if ($firstMatch->winner_next_match_number === null) {
                $this->cannotResolve('The stored opening-round progression is incomplete. Generate the bracket with a destination for every non-final opening-round match before recording winners.');
            }

            $sourceNumber = (int) $firstMatch->match_number;
            $destinationNumber = (int) $firstMatch->winner_next_match_number;
            if ($sourceNumber === $destinationNumber) {
                $this->cannotResolve('A match cannot advance to itself.');
            }

            $destinationBySource[$sourceNumber] = $destinationNumber;
            $nextLayer[] = $destinationNumber;
            $incomingCounts[$destinationNumber] = ($incomingCounts[$destinationNumber] ?? 0) + 1;
            $sourcesByDestination[$destinationNumber][] = $sourceNumber;
        }

        if (count($layers[$firstRoundNumber]) < 2) {
            $this->cannotResolve('The generated first round does not contain enough matches to resolve progression.');
        }

        foreach ($incomingCounts as $destination => $incomingCount) {
            if ($incomingCount !== 2) {
                $this->cannotResolve("Match {$destination} must receive winners from exactly two matches in the preceding round.");
            }
            [$leftSource, $rightSource] = $sourcesByDestination[$destination];
            $sourceOpponentByMatch[$leftSource] = $rightSource;
            $sourceOpponentByMatch[$rightSource] = $leftSource;
        }

        if (count($incomingCounts) * 2 !== $firstRound->count()) {
            $this->cannotResolve('The first-round progression links do not form complete match pairs.');
        }

        $nextLayer = array_values(array_unique($nextLayer));
        sort($nextLayer, SORT_NUMERIC);
        $layers[$firstRoundNumber + 1] = $nextLayer;

        foreach ($firstRound as $firstMatch) {
            if ($firstMatch->winner_plays_against_winner_of_match_number !== null) {
                $opponent = $firstRound->firstWhere(
                    'match_number',
                    (int) $firstMatch->winner_plays_against_winner_of_match_number,
                );
                if (!$opponent
                    || (int) $opponent->winner_next_match_number !== (int) $firstMatch->winner_next_match_number) {
                    $this->cannotResolve('The first-round opponent and winner destination links do not agree.');
                }
            }
        }

        $maxDefinedMatchNumber = max(
            max($layers[$firstRoundNumber]),
            max($nextLayer),
        );
        $destinationOpponentByMatch = [];

        // Each layer after the frontend-defined opening round pairs adjacent match numbers.
        // This reflects the bracket's stable match-number order, not completion order.
        $layerRound = $firstRoundNumber + 1;
        while (count($layers[$layerRound]) > 1) {
            $sourceLayer = $layers[$layerRound];
            if (count($sourceLayer) % 2 !== 0) {
                $this->cannotResolve("Round {$layerRound} has an odd number of matches and cannot be paired safely.");
            }

            $futureLayer = [];
            $nextStart = $maxDefinedMatchNumber + 1;
            for ($index = 0; $index < count($sourceLayer); $index += 2) {
                $left = $sourceLayer[$index];
                $right = $sourceLayer[$index + 1];
                $destination = $nextStart + intdiv($index, 2);
                $destinationBySource[$left] = $destination;
                $destinationBySource[$right] = $destination;
                $sourceOpponentByMatch[$left] = $right;
                $sourceOpponentByMatch[$right] = $left;
                $destinationOpponentByMatch[$left] = $right;
                $destinationOpponentByMatch[$right] = $left;
                $futureLayer[] = $destination;
            }

            $layerRound++;
            $layers[$layerRound] = $futureLayer;
            $maxDefinedMatchNumber = max($futureLayer);
        }

        $sourceRound = (int) $sourceMatch->round_number;
        $sourceNumber = (int) $sourceMatch->match_number;
        $sourceLayer = $layers[$sourceRound] ?? null;
        if ($sourceLayer === null || !in_array($sourceNumber, $sourceLayer, true)) {
            $this->cannotResolve('The source match is not part of the generated single-elimination bracket structure.');
        }

        $expectedDestination = $destinationBySource[$sourceNumber] ?? null;
        if ($expectedDestination === null) {
            $this->cannotResolve('No safe destination match can be determined for this source match.');
        }

        if ($sourceMatch->winner_next_match_number !== null
            && (int) $sourceMatch->winner_next_match_number !== $expectedDestination) {
            $this->cannotResolve('winner_next_match_number conflicts with the generated bracket progression.');
        }

        $destinationRound = $sourceRound + 1;
        $destinationLayer = $layers[$destinationRound] ?? null;
        if ($destinationLayer === null || !in_array($expectedDestination, $destinationLayer, true)) {
            $this->cannotResolve('The configured destination is missing from the generated bracket structure.');
        }

        $destinationPosition = array_search($expectedDestination, $destinationLayer, true);
        $nextDestination = $destinationBySource[$expectedDestination] ?? null;
        $opponentMatchNumber = $destinationOpponentByMatch[$expectedDestination] ?? null;

        if (count($destinationLayer) === 1) {
            $nextDestination = null;
            $opponentMatchNumber = null;
        } elseif ($nextDestination === null || $opponentMatchNumber === null || $destinationPosition === false) {
            $this->cannotResolve('The destination match does not have a complete next-round pairing.');
        }

        return [
            'destination_match_number' => $expectedDestination,
            'source_opponent_match_number' => $sourceOpponentByMatch[$sourceNumber] ?? null,
            'destination_opponent_match_number' => $opponentMatchNumber,
            'destination_winner_next_match_number' => $nextDestination,
        ];
    }

    private function cannotResolve(string $message): never
    {
        throw ValidationException::withMessages(['winner_next_match_number' => $message]);
    }
}
