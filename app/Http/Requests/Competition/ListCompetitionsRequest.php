<?php

namespace App\Http\Requests\Competition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ListCompetitionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['tournament', 'league'])],
            'timeframe' => ['sometimes', Rule::in(['upcoming', 'past'])],
            'country_id' => ['sometimes', 'integer', Rule::exists('countries', 'id')],
            'game_type' => ['sometimes', Rule::in(array_values(array_unique(array_column(config('disciplines'), 'game_type'))))],
            'discipline' => ['sometimes', Rule::in(array_column(config('disciplines'), 'name'))],
            'sort' => ['sometimes', Rule::in(['created_at', 'prize_pool'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $gameType = $this->input('game_type');
            $discipline = $this->input('discipline');

            if ($gameType && $discipline && ! collect(config('disciplines'))->contains(fn (array $option) =>
                $option['name'] === $discipline && $option['game_type'] === $gameType
            )) {
                $validator->errors()->add('discipline', 'The discipline must belong to the selected game type.');
            }
        }];
    }
}
