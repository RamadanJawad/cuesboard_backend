<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlayerCompetitionHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(['tournament', 'league'])],
            'filter' => ['sometimes', Rule::in(['all', 'upcoming', 'active', 'past', 'completed', 'live'])],
            'search' => ['sometimes', 'string', 'max:120'],
            'city' => ['sometimes', 'string', 'max:120'],
            'game_type' => ['sometimes', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
            'process_status' => ['sometimes', Rule::in(['waiting_registration', 'match_generated', 'in_progress', 'completed', 'cancelled'])],
            'sort' => ['sometimes', Rule::in(['date_desc', 'date_asc', 'name_asc', 'name_desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
