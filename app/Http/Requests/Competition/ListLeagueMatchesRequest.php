<?php

namespace App\Http\Requests\Competition;

class ListLeagueMatchesRequest extends ListLeagueDataRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'round_number' => ['sometimes', 'integer', 'min:1'],
        ]);
    }
}
