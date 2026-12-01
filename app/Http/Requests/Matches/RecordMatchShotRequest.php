<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordMatchShotRequest extends FormRequest
{
    public function authorize(): bool { return (bool) $this->user()?->is_organizer && $this->user()->organizer()->exists(); }
    public function rules(): array
    {
        return [
            'player_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'idempotency_key' => ['required', 'uuid', 'max:64'],
            'shot_type' => ['required', Rule::in(['break', 'pot_attempt', 'safety', 'escape', 'other'])],
            'shot_result' => ['required', Rule::in(['success', 'miss', 'foul'])],
            'ball_types' => ['sometimes', 'array'], 'ball_types.*' => ['string', 'max:20'],
            'foul_points' => ['sometimes', 'integer', 'between:4,7'],
        ];
    }
}
