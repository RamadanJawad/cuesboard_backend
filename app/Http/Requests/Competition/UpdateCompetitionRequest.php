<?php

namespace App\Http\Requests\Competition;

use App\Rules\ValidCompetitionPlayerName;

class UpdateCompetitionRequest extends CompetitionRequest
{
    protected function prepareForValidation(): void
    {
        $this->normalizePlayerNamesInput('player_names_to_add');
    }

    public function authorize(): bool
    {
        return $this->user()?->type === 'admin' || parent::authorize();
    }

    public function rules(): array
    {
        if ($this->user()?->type === 'admin') {
            return [
                'is_featured' => ['required', 'boolean'],
            ];
        }

        return array_merge($this->competitionRules(true), [
            'player_ids_to_add' => ['sometimes', 'array', 'max:500'],
            'player_ids_to_add.*' => ['required', 'integer', 'distinct', 'exists:players,id'],
            'player_ids_to_remove' => ['sometimes', 'array', 'max:500'],
            'player_ids_to_remove.*' => ['required', 'integer', 'distinct', 'exists:players,id'],
            'player_names_to_add' => ['sometimes', 'array', 'max:100'],
            'player_names_to_add.*' => ['required', 'string', 'max:255', new ValidCompetitionPlayerName()],
        ]);
    }
}
