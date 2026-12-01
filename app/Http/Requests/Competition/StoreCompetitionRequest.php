<?php

namespace App\Http\Requests\Competition;

use App\Rules\ValidCompetitionPlayerName;

class StoreCompetitionRequest extends CompetitionRequest
{
    protected function prepareForValidation(): void
    {
        $this->normalizePlayerNamesInput('player_names');
    }

    public function rules(): array
    {
        $rules = $this->competitionRules(false);
        $rules['player_ids'] = ['sometimes', 'array', 'max:500'];
        $rules['player_ids.*'] = ['required', 'integer', 'distinct', 'exists:players,id'];
        $rules['player_names'] = ['sometimes', 'array', 'max:100'];
        $rules['player_names.*'] = ['required', 'string', 'max:255', new ValidCompetitionPlayerName()];

        $type = $this->input('type');
        if (!in_array($type, ['tournament', 'league'], true)) {
            return $rules;
        }

        $requiredFields = [
            'name', 'description', 'country_id', 'city', 'visibility', 'game_type', 'discipline',
            'ruleset', 'win_condition_type', 'handicap', 'division',
            'break_format', 'max_players', 'start_date', 'end_date', 'registration_start_date',
            'registration_deadline', 'timezone', 'check_in_time', 'first_match_time', 'last_match_time',
            'checkout_time', 'registration_type', 'approval_required', 'entry_fee', 'prize_pool',
            'currency', 'prize_notes', 'refund_policy', 'dress_type',
            'contact_email', 'support_contact', 'primary_venue_id', 'venues', 'cover',
        ];

        $defaultedFields = [
            'visibility', 'registration_type', 'approval_required', 'registration_start_date',
            'registration_deadline', 'start_date', 'end_date', 'timezone', 'check_in_time',
            'first_match_time', 'last_match_time', 'checkout_time', 'support_contact',
            'contact_email', 'dress_type', 'refund_policy',
        ];
        $requiredFields = array_values(array_diff($requiredFields, $defaultedFields));

        if ($type === 'tournament') {
            $requiredFields[] = 'format';
            if ($this->input('format') === 'round_robin') {
                $requiredFields = array_merge($requiredFields, ['rounds', 'points_system']);
            }
        } else {
            $requiredFields = array_merge($requiredFields, [
                'rounds', 'points_system', 'season_name', 'match_days', 'match_frequency', 'break_weeks',
            ]);
        }

        foreach ($requiredFields as $field) {
            $rules[$field] = array_values(array_merge(
                ['required'],
                array_filter($rules[$field], fn ($rule) => !is_string($rule)
                    || !in_array($rule, ['sometimes', 'nullable'], true)),
            ));
        }

        if ($this->input('win_condition_type') === 'race_to') {
            $rules['race_to'] = array_values(array_merge(
                ['required'],
                array_filter($rules['race_to'], fn ($rule) => !is_string($rule)
                    || !in_array($rule, ['sometimes', 'nullable'], true)),
            ));
        } elseif ($this->input('win_condition_type') === 'best_of') {
            $rules['best_of'] = array_values(array_merge(
                ['required'],
                array_filter($rules['best_of'], fn ($rule) => !is_string($rule)
                    || !in_array($rule, ['sometimes', 'nullable'], true)),
            ));
        }

        $rules['venues'] = ['required', 'array', 'min:1', 'max:100'];
        if ($type === 'league') {
            $rules['match_days'][] = 'min:1';
        }

        return $rules;
    }
}
