<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlayerMatchHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'filter' => ['sometimes', Rule::in(['all', 'upcoming', 'completed', 'in_progress', 'unscheduled'])],
            'search' => ['sometimes', 'string', 'max:120'],
            'competition_id' => ['sometimes', 'integer', 'min:1'],
            'game_type' => ['sometimes', 'string', 'max:80'],
            'opponent_id' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', Rule::in(['date_desc', 'date_asc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
