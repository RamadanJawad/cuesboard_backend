<?php

namespace App\Http\Requests\Challenges;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateChallengeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'player_2_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'discipline' => ['required', 'string', Rule::in(array_column(config('disciplines'), 'name'))],
            'win_condition_type' => ['required', Rule::in(['best_of', 'race_to'])],
            'best_of' => ['nullable', 'required_if:win_condition_type,best_of', 'prohibited_unless:win_condition_type,best_of', 'integer', 'min:1', 'max:4294967295'],
            'race_to' => ['nullable', 'required_if:win_condition_type,race_to', 'prohibited_unless:win_condition_type,race_to', 'integer', 'min:1', 'max:4294967295'],
            'break_format' => ['required', 'string', Rule::in(['winner_break', 'alternate_break', 'alterante_break'])],
            'scoring_options' => ['sometimes', 'array'],
            'scoring_options.unit_target' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'scoring_options.rack_variant' => ['sometimes', Rule::in(['short_9_ball', 'full_15_ball'])],
            'idempotency_key' => ['required', 'uuid', 'max:64'],
            'creator_user_id' => ['prohibited'],
            'player_1_id' => ['prohibited'],
            'challenge_statuses' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
