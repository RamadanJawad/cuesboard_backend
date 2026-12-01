<?php

namespace App\Services\Matches;

use Illuminate\Validation\ValidationException;

/** Pure, competition-independent scoring calculations shared by Matches and Challenges. */
class DisciplineScoringRules
{
    /** @return array{is_snooker:bool,is_foul:bool,points_awarded:int} */
    public function calculateShot(string $gameType, string $discipline, array $balls, string $shotResult, ?int $foulPoints): array
    {
        $snooker = str_contains(strtolower($gameType.' '.$discipline), 'snooker');
        $foul = $shotResult === 'foul';
        $points = 0;

        if ($snooker) {
            $values = ['red' => 1, 'yellow' => 2, 'green' => 3, 'brown' => 4, 'blue' => 5, 'pink' => 6, 'black' => 7];
            foreach ($balls as $ball) {
                if (! isset($values[strtolower((string) $ball)])) {
                    throw ValidationException::withMessages(['ball_types' => 'Snooker ball_types must contain red, yellow, green, brown, blue, pink, or black.']);
                }
            }
            $colours = array_filter(array_map(fn ($ball) => strtolower((string) $ball), $balls), fn ($ball) => $ball !== 'red');
            if (count(array_unique($colours)) !== count($colours)) {
                throw ValidationException::withMessages(['ball_types' => 'A colour ball cannot appear more than once in one Snooker shot.']);
            }
            if ($foul) {
                if ($foulPoints === null || $foulPoints < 4 || $foulPoints > 7) {
                    throw ValidationException::withMessages(['foul_points' => 'For a Snooker foul, foul_points must be an integer from 4 through 7.']);
                }
                $points = $foulPoints;
            } elseif ($shotResult === 'success') {
                $points = array_sum(array_map(fn ($ball) => $values[strtolower((string) $ball)], $balls));
            } elseif ($balls !== []) {
                throw ValidationException::withMessages(['ball_types' => 'A miss cannot include potted balls.']);
            }
        } else {
            foreach ($balls as $ball) {
                if (! preg_match('/^(?:[1-9]|1[0-5])$/', (string) $ball)) {
                    throw ValidationException::withMessages(['ball_types' => 'Pool ball_types must use ball numbers from 1 through 15.']);
                }
            }
            if (count(array_unique($balls)) !== count($balls)) {
                throw ValidationException::withMessages(['ball_types' => 'A numbered Pool ball cannot appear more than once in one shot.']);
            }
            if ($shotResult !== 'success' && $balls !== []) {
                throw ValidationException::withMessages(['ball_types' => 'Only a successful shot can include potted balls.']);
            }
        }

        return ['is_snooker' => $snooker, 'is_foul' => $foul, 'points_awarded' => $points];
    }

    public function assertManualUnitWinner(int $player1Points, int $player2Points, int $player1Id, int $player2Id, int $winnerId, int $target): void
    {
        if ($player1Points === $player2Points) {
            throw ValidationException::withMessages(['winner_id' => 'Point-scored units require a non-tied recorded score.']);
        }
        $scoreWinner = $player1Points > $player2Points ? $player1Id : $player2Id;
        if ($scoreWinner !== $winnerId) {
            throw ValidationException::withMessages(['winner_id' => 'The selected winner must match the recorded points.']);
        }
        $winnerPoints = $winnerId === $player1Id ? $player1Points : $player2Points;
        if ($target > 0 && $winnerPoints < $target) {
            throw ValidationException::withMessages(['unit' => 'The recorded winner has not reached the configured points target.']);
        }
    }

    public function assertEnteredFrameWinner(?int $player1Points, ?int $player2Points, int $player1Id, int $player2Id, int $winnerId): void
    {
        if ($player1Points === null || $player2Points === null || $player1Points === $player2Points) {
            throw ValidationException::withMessages(['score' => 'A recorded frame result must contain two different point totals.']);
        }
        $scoreWinner = $player1Points > $player2Points ? $player1Id : $player2Id;
        if ($scoreWinner !== $winnerId) {
            throw ValidationException::withMessages(['winner_id' => 'The selected winner must match the recorded points.']);
        }
    }
}
