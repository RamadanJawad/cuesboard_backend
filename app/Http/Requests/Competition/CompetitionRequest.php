<?php

namespace App\Http\Requests\Competition;

use App\Models\Competition\Competition;
use App\Support\CompetitionPlayerName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class CompetitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    protected function competitionRules(bool $partial): array
    {
        $optional = $partial ? ['sometimes', 'nullable'] : ['nullable'];
        $text = fn (int $max = 255): array => [...$optional, 'string', 'max:'.$max];
        $date = [...$optional, 'date'];
        $time = [...$optional, 'date_format:H:i'];

        return [
            'type' => $partial ? ['prohibited'] : ['required', Rule::in(['tournament', 'league'])],
            'organizer_id' => ['prohibited'],
            'status' => $partial
                ? ['sometimes', Rule::in(['draft', 'published'])]
                : ['required', Rule::in(['draft', 'published'])],
            'is_featured' => ['prohibited'],
            'published_at' => ['prohibited'],
            'name' => $text(),
            'description' => [...$optional, 'string', 'max:20000'],
            'country_id' => [...$optional, 'integer', Rule::exists('countries', 'id')],
            'city' => $text(),
            'visibility' => [...$optional, Rule::in(['public', 'unlisted', 'private'])],
            'game_type' => [...$optional, Rule::in(array_values(array_unique(array_column(config('disciplines'), 'game_type'))))],
            'discipline' => [...$optional, 'string', Rule::in(array_column(config('disciplines'), 'name'))],
            'ruleset' => [...$optional, 'string', Rule::in(array_values(array_unique(array_merge(
                ['World Pool Rules', 'International Rules', 'Custom Rules', 'World Snooker Rules'],
                array_filter(array_column(config('disciplines'), 'ruleset')),
            ))))],
            'format' => [...$optional, Rule::in([
                'single_elimination', 'double_elimination', 'round_robin',
            ])],
            'win_condition_type' => $partial
                ? ['sometimes', Rule::in(['race_to', 'best_of'])]
                : ['required', Rule::in(['race_to', 'best_of'])],
            'race_to' => [...$optional, 'integer', 'min:1', 'max:4294967295'],
            'best_of' => [...$optional, 'integer', 'min:1', 'max:4294967295'],
            'scoring_options' => [...$optional, 'array'],
            'scoring_options.unit_target' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'scoring_options.rack_variant' => ['sometimes', Rule::in(['short_9_ball', 'full_15_ball'])],
            'rounds' => [...$optional, 'integer', 'min:1', 'max:4294967295'],
            'points_system' => [...$optional, 'array'],
            'points_system.win' => ['required_with:points_system', 'integer', 'min:0'],
            'points_system.draw' => ['sometimes', 'integer', 'min:0'],
            'points_system.loss' => ['required_with:points_system', 'integer', 'min:0'],
            'handicap' => ['sometimes', 'boolean'],
            'division' => $text(),
            'break_format' => $text(),
            'max_players' => [...$optional, 'integer', 'min:2', 'max:4294967295'],
            'start_date' => $date,
            'end_date' => $date,
            'registration_start_date' => $date,
            'registration_deadline' => $date,
            'timezone' => [...$optional, 'timezone'],
            'check_in_time' => $time,
            'first_match_time' => $time,
            'last_match_time' => $time,
            'checkout_time' => $time,
            'estimated_match_value' => [...$optional, 'integer', 'min:1', 'max:260'],
            'estimated_match_type' => [...$optional, Rule::in(['hour', 'minute'])],
            'registration_type' => [...$optional, Rule::in(['open', 'invite_only'])],
            'approval_required' => ['sometimes', 'boolean'],
            'entry_fee' => [...$optional, 'numeric', 'min:0', 'decimal:0,2'],
            'accepted_payment_methods' => [...$optional, 'array', 'max:3'],
            'accepted_payment_methods.*' => ['required', 'string', Rule::in(Competition::PAYMENT_METHODS), 'distinct:strict'],
            'prize_pool' => [...$optional, 'numeric', 'min:0', 'decimal:0,2'],
            'currency' => [...$optional, 'string', 'size:3', Rule::in(config('currency_codes'))],
            'prize_notes' => [...$optional, 'string', 'max:10000'],
            'refund_policy' => [...$optional, 'string', 'max:10000'],
            'player_requirements' => [...$optional, 'string', 'max:10000'],
            'rules' => [...$optional, 'string', 'max:20000'],
            'dress_type' => $text(),
            'welcome_message' => [...$optional, 'string', 'max:10000'],
            'contact_email' => [...$optional, 'email', 'max:255'],
            'whatsapp' => $text(),
            'support_contact' => $text(),
            'stream_url' => [...$optional, 'url', 'max:2048'],
            'social_links' => [...$optional, 'array'],
            'social_links.*' => ['nullable', 'url', 'max:2048'],
            'season_name' => $text(),
            'match_days' => [...$optional, 'array'],
            'match_days.*' => ['string', Rule::in(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])],
            'match_frequency' => [...$optional, Rule::in(['Daily', 'Weekly', 'Monthly'])],
            'break_weeks' => [...$optional, 'integer', 'min:0', 'max:4294967295'],
            'primary_venue_id' => [...$optional, 'integer', Rule::exists('venues', 'id')],
            'tags' => ['sometimes', 'array', 'max:30'],
            'tags.*' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'venues' => ['sometimes', 'array', 'max:100'],
            'venues.*' => ['required', 'integer', 'distinct', Rule::exists('venues', 'id')],
            'cover' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'documents' => $partial ? ['prohibited'] : ['sometimes', 'array', 'max:10'],
            'documents.*' => $partial
                ? ['prohibited']
                : ['file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $this->validationData();
            $gameType = $data['game_type'] ?? null;
            $discipline = $data['discipline'] ?? null;
            $ruleset = $data['ruleset'] ?? null;

            if ($gameType && $discipline) {
                if (! collect(config('disciplines'))->contains(fn (array $option) =>
                    $option['name'] === $discipline && $option['game_type'] === $gameType
                )) {
                    $validator->errors()->add('discipline', 'The discipline must belong to the selected game type.');
                }
            }

            if ($gameType && $ruleset) {
                $validRulesets = $gameType === 'Pool'
                    ? ['World Pool Rules', 'International Rules', 'Custom Rules', 'CueStandings 7-Ball Manual Result v1', 'WPA Rules of Heyball effective 2025-08-16']
                    : ['World Snooker Rules', 'Custom Rules', 'World Snooker Shoot Out Rules'];
                if (!in_array($ruleset, $validRulesets, true)) {
                    $validator->errors()->add('ruleset', 'The ruleset must belong to the selected game type.');
                }
            }

            $effectiveDiscipline = $discipline ?? ($this->route('competition') instanceof Competition ? $this->route('competition')->discipline : null);
            $disciplineProfile = collect(config('disciplines'))->firstWhere('name', $effectiveDiscipline);
            if ($disciplineProfile && !empty($disciplineProfile['ruleset'])) {
                $effectiveRuleset = $ruleset ?? ($this->route('competition') instanceof Competition ? $this->route('competition')->ruleset : null);
                if ($effectiveRuleset !== $disciplineProfile['ruleset']) {
                    $validator->errors()->add('ruleset', 'This discipline requires the published ruleset: '.$disciplineProfile['ruleset'].'.');
                }
            }

            $effectiveWinType = $data['win_condition_type'] ?? ($this->route('competition') instanceof Competition ? $this->route('competition')->win_condition_type : null);
            if (($disciplineProfile['scoring_profile']['mode'] ?? null) === 'point_based' && $effectiveWinType !== 'race_to') {
                $validator->errors()->add('win_condition_type', 'This point-based discipline requires a race_to points target.');
            }

            $scoringOptions = $data['scoring_options'] ?? [];
            $allowedScoringOptions = match ($effectiveDiscipline) {
                'One Pocket' => ['unit_target'],
                'Bank Pool' => ['unit_target', 'rack_variant'],
                default => [],
            };
            if (array_diff(array_keys($scoringOptions), $allowedScoringOptions) !== []) {
                $validator->errors()->add('scoring_options', 'These scoring options are not supported for the selected discipline.');
            }

            if (($data['type'] ?? null) === 'league' && !empty($data['format']) && $data['format'] !== 'round_robin') {
                $validator->errors()->add('format', 'League format must be round_robin.');
            }

            $competition = $this->route('competition') instanceof Competition ? $this->route('competition') : null;
            $fee = $data['entry_fee'] ?? $competition?->entry_fee ?? null;
            $isPaid = preg_match('/[1-9]/', (string) ($fee ?? '0.00')) === 1;
            $configuredMethods = array_key_exists('accepted_payment_methods', $data)
                ? $data['accepted_payment_methods']
                : $competition?->accepted_payment_methods;
            $legacyPaidCompetition = $competition !== null
                && $competition->accepted_payment_methods === null
                && preg_match('/[1-9]/', (string) ($competition->entry_fee ?? '0.00')) === 1
                && !array_key_exists('accepted_payment_methods', $data);
            if ($isPaid && !$legacyPaidCompetition && (!is_array($configuredMethods) || $configuredMethods === [])) {
                $validator->errors()->add('accepted_payment_methods', 'Paid competitions must enable at least one payment method.');
            }

            if (isset($data['points_system'])) {
                $scoring = $data['points_system'];
                $keys = array_keys($scoring);
                sort($keys);
                $threePoints = $keys === ['draw', 'loss', 'win']
                    && (int) $scoring['win'] === 3
                    && (int) $scoring['draw'] === 1
                    && (int) $scoring['loss'] === 0;
                $twoPoints = $keys === ['loss', 'win']
                    && (int) $scoring['win'] === 2
                    && (int) $scoring['loss'] === 0;
                $valid = $threePoints || $twoPoints;
                if (!$valid) {
                    $validator->errors()->add('points_system', 'Select one of the supported win/draw/loss scoring presets.');
                }
            }

            foreach ([['start_date', 'end_date'], ['registration_start_date', 'registration_deadline'], ['registration_deadline', 'start_date']] as [$earlier, $later]) {
                if (!empty($data[$earlier]) && !empty($data[$later]) && $data[$earlier] > $data[$later]) {
                    $validator->errors()->add($later, "The {$later} must be on or after {$earlier}.");
                }
            }

            if (array_key_exists('primary_venue_id', $data) && $data['primary_venue_id'] !== null
                && array_key_exists('venues', $data)
                && !in_array((int) $data['primary_venue_id'], array_map('intval', $data['venues']), true)) {
                $validator->errors()->add('primary_venue_id', 'The primary venue must be included in venues.');
            }

            $competition = $this->route('competition');
            $existing = $this->isMethod('PATCH') && $competition instanceof Competition
                ? $competition
                : null;
            $winConditionType = array_key_exists('win_condition_type', $data)
                ? $data['win_condition_type']
                : $existing?->win_condition_type;
            $raceTo = array_key_exists('race_to', $data) ? $data['race_to'] : $existing?->race_to;
            $bestOf = array_key_exists('best_of', $data) ? $data['best_of'] : $existing?->best_of;

            if ($winConditionType === 'race_to' && $raceTo === null) {
                $validator->errors()->add('race_to', 'The race_to field is required when win_condition_type is race_to.');
            } elseif ($winConditionType === 'best_of' && $bestOf === null) {
                $validator->errors()->add('best_of', 'The best_of field is required when win_condition_type is best_of.');
            }

            $estimatedMatchType = array_key_exists('estimated_match_type', $data)
                ? $data['estimated_match_type']
                : $existing?->estimated_match_type;
            $estimatedMatchValue = array_key_exists('estimated_match_value', $data)
                ? $data['estimated_match_value']
                : $existing?->estimated_match_value;

            if ($estimatedMatchType === null && $estimatedMatchValue !== null) {
                $validator->errors()->add('estimated_match_type', 'The estimated match type is required when a value is provided.');
            } elseif ($estimatedMatchType !== null && $estimatedMatchValue === null) {
                $validator->errors()->add('estimated_match_value', 'The estimated match value is required when a type is provided.');
            } elseif ($estimatedMatchType === 'hour' && (int) $estimatedMatchValue > 12) {
                $validator->errors()->add('estimated_match_value', 'The estimated match value cannot exceed 12 when the type is hour.');
            }
        }];
    }

    protected function normalizePlayerNamesInput(string $field): void
    {
        $names = $this->input($field);
        if (! is_array($names)) {
            return;
        }

        $this->merge([
            $field => array_map(
                static fn (mixed $name): mixed => CompetitionPlayerName::normalize($name) ?? $name,
                $names,
            ),
        ]);
    }
}
