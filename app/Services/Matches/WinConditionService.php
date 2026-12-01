<?php

namespace App\Services\Matches;

use App\Models\Competition\Competition;
use Illuminate\Validation\ValidationException;

class WinConditionService
{
    /** @return array<string, mixed> */
    public function calculate(Competition $competition): array
    {
        $profile = collect(config('disciplines'))->firstWhere('name', $competition->discipline)['scoring_profile'] ?? null;
        $options = $competition->scoring_options ?? [];
        $profile = $this->applyScoringOptions($profile, $options);
        return $this->calculateFor(
            (string) $competition->win_condition_type,
            $competition->best_of === null ? null : (int) $competition->best_of,
            $competition->race_to === null ? null : (int) $competition->race_to,
            $profile,
            'competition',
        );
    }

    /** @param array<string, mixed>|null $profile @param array<string, mixed> $options @return array<string, mixed>|null */
    public function applyScoringOptions(?array $profile, array $options): ?array
    {
        if (! $profile) return null;
        if (($profile['rack_variant'] ?? null) === 'short_9_ball' && ($options['rack_variant'] ?? null) === 'full_15_ball') {
            $profile['rack_variant'] = 'full_15_ball';
            $profile['unit_target'] = 8;
        }
        return array_replace($profile, array_intersect_key($options, array_flip(['unit_target', 'rack_variant'])));
    }

    /**
     * Context-free win-condition rules shared by competition matches and Challenges.
     * The caller owns discipline lookup, authorization and lifecycle orchestration.
     *
     * @param array<string, mixed>|null $profile
     * @return array<string, mixed>
     */
    public function calculateFor(string $winConditionType, ?int $bestOf, ?int $raceTo, ?array $profile, string $errorKey = 'competition'): array
    {
        if (($profile['mode'] ?? null) === 'point_based') {
            if ($winConditionType !== 'race_to' || ($raceTo ?? 0) < 1) {
                throw ValidationException::withMessages([$errorKey => 'Point-based disciplines require a positive race_to point target.']);
            }

            return [
                'mode' => 'point_based', 'unit_type' => $profile['unit_type'],
                'winning_target' => $raceTo, 'maximum_units' => 1,
                'unit_target' => null, 'scoring_profile' => $profile,
            ];
        }
        if ($winConditionType === 'race_to' && ($raceTo ?? 0) > 0) {
            return ['mode' => $profile['mode'] ?? 'rack_based', 'unit_type' => $profile['unit_type'] ?? null,
                'winning_target' => $raceTo, 'maximum_units' => (2 * $raceTo) - 1,
                'unit_target' => $profile['unit_target'] ?? null, 'scoring_profile' => $profile];
        }
        if ($winConditionType === 'best_of' && ($bestOf ?? 0) > 0 && $bestOf % 2 === 1) {
            return ['mode' => $profile['mode'] ?? 'rack_based', 'unit_type' => $profile['unit_type'] ?? null,
                'winning_target' => intdiv($bestOf, 2) + 1, 'maximum_units' => $bestOf,
                'unit_target' => $profile['unit_target'] ?? null, 'scoring_profile' => $profile];
        }
        $message = $errorKey === 'competition'
            ? 'The competition must have a valid race_to or odd best_of scoring configuration before a match can start.'
            : 'The scoring configuration must use a positive race_to or an odd positive best_of.';
        throw ValidationException::withMessages([$errorKey => $message]);
    }
}
