<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use Illuminate\Validation\ValidationException;

/** Builds the complete, deterministic winner/loser routing graph from the submitted opening round. */
class DoubleEliminationBracketResolver
{
    /** @param array<int,array<string,mixed>> $matches */
    public function validateOpeningRoundPayload(array $matches): void
    {
        if ($matches === []) return;
        $firstRound = min(array_map(fn ($match) => (int) $match['round_number'], $matches));
        $opening = array_values(array_filter($matches, fn ($match) => (int) $match['round_number'] === $firstRound));
        $winners = [];
        $losers = [];
        $numbers = array_map(fn ($match) => (int) $match['match_number'], $opening);
        foreach ($opening as $index => $match) {
            if (filter_var($match['is_player_2_bye'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $this->invalid("Double-elimination BYE progression is not supported yet (matches.{$index}). Submit a complete no-BYE opening round.");
            }
            $winner = $match['winner_next_match_number'] ?? null;
            $loser = $match['loser_next_match_number'] ?? null;
            if ($winner === null || $loser === null) {
                $this->invalid("Every no-BYE opening match must define both winner_next_match_number and loser_next_match_number (matches.{$index}).");
            }
            if (in_array((int) $winner, $numbers, true) || in_array((int) $loser, $numbers, true) || (int) $winner === (int) $loser) {
                $this->invalid("Opening-round destinations must be unique from source match numbers and from each other (matches.{$index}).");
            }
            $winners[(int) $winner][] = $index;
            $losers[(int) $loser][] = $index;
        }
        foreach ([$winners, $losers] as $groups) {
            foreach ($groups as $destination => $sources) {
                if (count($sources) !== 2) $this->invalid("Opening bracket destination {$destination} must receive exactly two source matches.");
            }
        }
        if (array_intersect(array_keys($winners), array_keys($losers)) !== []) {
            $this->invalid('A match number cannot be used as both a winners-bracket and losers-bracket destination.');
        }
    }

    /** @return array{number:int,round:int,type:string,side:string,winner_next:?int,loser_next:?int,incoming:array<int,array{number:int,result:string}>} */
    public function node(Competition $competition, int $matchNumber): array
    {
        return $this->graph($competition)[$matchNumber]
            ?? throw ValidationException::withMessages(['match' => "Match {$matchNumber} is not part of the generated double-elimination bracket."]);
    }

    /** @return array<int,array{number:int,round:int,type:string,side:string,winner_next:?int,loser_next:?int,incoming:array<int,array{number:int,result:string}>}> */
    private function graph(Competition $competition): array
    {
        $all = $competition->matches()->orderBy('round_number')->orderBy('match_number')->get();
        $openingRound = (int) ($all->min('round_number') ?? 0);
        $opening = $all->where('round_number', $openingRound)->sortBy('match_number')->values();
        if ($openingRound < 1 || $opening->count() < 2) {
            $this->invalid('The opening winners-bracket round is incomplete.');
        }

        $groups = [];
        foreach ($opening as $match) {
            if ($match->winner_next_match_number === null) {
                $this->invalid('Every opening winners-bracket match must define winner_next_match_number.');
            }
            $groups[(int) $match->winner_next_match_number]['winner'][] = (int) $match->match_number;
            if ($match->loser_next_match_number !== null && !$match->is_player_2_bye) {
                $groups[(int) $match->loser_next_match_number]['loser'][] = (int) $match->match_number;
            }
        }

        $winnerLayer = array_keys(array_filter($groups, fn ($group) => isset($group['winner'])));
        sort($winnerLayer, SORT_NUMERIC);
        foreach ($winnerLayer as $number) {
            if (count($groups[$number]['winner']) !== 2) {
                $this->invalid("Winners-bracket destination {$number} must have exactly two incoming winners.");
            }
        }
        $loserLayer = array_keys(array_filter($groups, fn ($group) => isset($group['loser'])));
        sort($loserLayer, SORT_NUMERIC);
        if ($loserLayer === []) {
            $this->invalid('Opening winners-bracket matches must define losers-bracket destinations.');
        }
        foreach ($loserLayer as $number) {
            if (count($groups[$number]['loser']) !== 2) {
                $this->invalid("Opening losers-bracket destination {$number} must have exactly two incoming losers; BYE progression is not supported for this bracket shape.");
            }
        }

        $graph = [];
        $put = function (int $number, int $round, string $type, string $side, ?int $winner, ?int $loser, array $incoming) use (&$graph): void {
            usort($incoming, fn ($a, $b) => (($a['result'] === 'winner' ? 0 : 1) <=> ($b['result'] === 'winner' ? 0 : 1)) ?: ($a['number'] <=> $b['number']));
            $graph[$number] = ['number' => $number, 'round' => $round, 'type' => $type, 'side' => $side, 'winner_next' => $winner, 'loser_next' => $loser, 'incoming' => $incoming];
        };

        $openingNumbers = $opening->pluck('match_number')->map(fn ($n) => (int) $n)->all();
        $openingWinnerTargets = $winnerLayer;
        $openingLoserTargets = $loserLayer;
        foreach ($opening as $match) {
            $put((int) $match->match_number, $openingRound, $match->round_type, 'winners', (int) $match->winner_next_match_number, $match->loser_next_match_number === null ? null : (int) $match->loser_next_match_number, []);
        }

        $winnerLayers = [$openingNumbers, $openingWinnerTargets];
        $maxWinner = max(array_merge($openingNumbers, $openingWinnerTargets));
        while (count(end($winnerLayers)) > 1) {
            $source = end($winnerLayers);
            if (count($source) % 2 !== 0) $this->invalid('Winners-bracket matches cannot be paired deterministically.');
            $next = [];
            for ($i = 0; $i < count($source); $i += 2) $next[] = ++$maxWinner;
            $winnerLayers[] = $next;
        }

        $openingLoserMax = max(array_merge($openingWinnerTargets, $openingLoserTargets));
        $nextNumber = max($maxWinner, $openingLoserMax) + 1;
        $loserRound = $openingRound + 1;
        $l1 = [];
        foreach ($openingLoserTargets as $number) {
            $incoming = array_map(fn ($n) => ['number' => $n, 'result' => 'loser'], $groups[$number]['loser']);
            $put($number, $loserRound, $this->roundType(count($openingLoserTargets)), 'losers', null, null, $incoming);
            $l1[] = $number;
        }

        // For every non-final winners round, pair each winners-bracket loser
        // with the corresponding previous losers-bracket winner in natural order.
        $previousLoserLayer = $l1;
        $previousLoserRound = $loserRound;
        for ($wi = 1; $wi < count($winnerLayers) - 1; $wi++) {
            $wLayer = $winnerLayers[$wi];
            if (count($wLayer) !== count($previousLoserLayer)) $this->invalid('Winner and loser bracket layers do not align.');
            $dropLayer = [];
            $dropRound = $previousLoserRound + 1;
            foreach ($wLayer as $i => $winnerNumber) {
                $nodeNumber = $nextNumber + $i;
                $incoming = [
                    ['number' => $previousLoserLayer[$i], 'result' => 'winner'],
                    ['number' => $winnerNumber, 'result' => 'loser'],
                ];
                $put($nodeNumber, $dropRound, $this->roundType(count($wLayer)), 'losers', null, null, $incoming);
                $graph[$winnerNumber]['loser_next'] = $nodeNumber;
                $graph[$previousLoserLayer[$i]]['winner_next'] = $nodeNumber;
                $dropLayer[$i] = $nodeNumber;
            }
            $nextNumber += count($wLayer);
            ksort($dropLayer);
            $dropLayer = array_values($dropLayer);

            $pairedLayer = [];
            $pairRound = $dropRound + 1;
            for ($i = 0; $i < count($dropLayer); $i += 2) {
                $nodeNumber = $nextNumber++;
                $incoming = [
                    ['number' => $dropLayer[$i], 'result' => 'winner'],
                    ['number' => $dropLayer[$i + 1], 'result' => 'winner'],
                ];
                $put($nodeNumber, $pairRound, $this->roundType(intdiv(count($dropLayer), 2)), 'losers', null, null, $incoming);
                $graph[$dropLayer[$i]]['winner_next'] = $nodeNumber;
                $graph[$dropLayer[$i + 1]]['winner_next'] = $nodeNumber;
                $pairedLayer[] = $nodeNumber;
            }
            $previousLoserLayer = $pairedLayer;
            $previousLoserRound = $pairRound;
        }

        $winnerFinal = end($winnerLayers);
        $winnerFinalNumber = $winnerFinal[0];
        if (count($previousLoserLayer) !== 1) $this->invalid('The terminal losers-bracket feeder is ambiguous.');
        $terminalNumber = $nextNumber;
        $terminalRound = max($graph[$winnerFinalNumber]['round'] ?? ($openingRound + count($winnerLayers) - 1), $graph[$previousLoserLayer[0]]['round']) + 1;
        $put($terminalNumber, $terminalRound, 'final', 'losers', null, null, [
            ['number' => $previousLoserLayer[0], 'result' => 'winner'],
            ['number' => $winnerFinalNumber, 'result' => 'loser'],
        ]);
        $graph[$previousLoserLayer[0]]['winner_next'] = $terminalNumber;
        // Add all dynamically numbered winners-bracket nodes and their incoming sources.
        for ($layerIndex = 1; $layerIndex < count($winnerLayers); $layerIndex++) {
            $layer = $winnerLayers[$layerIndex];
            $previous = $winnerLayers[$layerIndex - 1];
            foreach ($layer as $i => $number) {
                $feeders = array_slice($previous, $i * 2, 2);
                $nextLayer = $winnerLayers[$layerIndex + 1] ?? [];
                $next = $nextLayer === [] ? null : $nextLayer[intdiv($i, 2)];
                $opponents = count($layer) > 1 ? $layer[$i % 2 === 0 ? $i + 1 : $i - 1] : null;
                $loserDestination = $graph[$number]['loser_next'] ?? null;
                $graph[$number] = ['number' => $number, 'round' => $openingRound + $layerIndex, 'type' => $layerIndex === count($winnerLayers) - 1 ? 'final' : $this->roundType(count($layer)), 'side' => 'winners', 'winner_next' => $next, 'loser_next' => $loserDestination, 'incoming' => array_map(fn ($n) => ['number' => $n, 'result' => 'winner'], $feeders)];
                if ($opponents !== null) $graph[$number]['opponent'] = $opponents;
            }
        }
        $finalPrevious = $winnerLayers[count($winnerLayers) - 2];
        $graph[$winnerFinalNumber] = [
            'number' => $winnerFinalNumber,
            'round' => $openingRound + count($winnerLayers) - 1,
            'type' => 'final',
            'side' => 'winners',
            'winner_next' => null,
            'loser_next' => $terminalNumber,
            'incoming' => array_map(fn ($n) => ['number' => $n, 'result' => 'winner'], $finalPrevious),
        ];

        // Opening loser's destinations need deterministic next-round feeders.
        return $graph;
    }

    private function roundType(int $matches): string
    {
        return match (true) {
            $matches >= 16 => 'round_of_32',
            $matches >= 8 => 'round_of_16',
            $matches >= 4 => 'quarter_final',
            default => 'semi_final',
        };
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['bracket' => $message]);
    }
}
