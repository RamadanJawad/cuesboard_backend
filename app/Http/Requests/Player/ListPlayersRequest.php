<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListPlayersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:120'],
            'country_id' => ['sometimes', 'integer', 'exists:countries,id'],
            'gender' => ['sometimes', 'in:male,female'],
            'international_rank_min' => ['sometimes', 'integer', 'min:0'],
            'international_rank_max' => ['sometimes', 'integer', 'min:0'],
            'cue_rank_min' => ['sometimes', 'integer', 'min:0'],
            'cue_rank_max' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ([
                ['international_rank_min', 'international_rank_max'],
                ['cue_rank_min', 'cue_rank_max'],
            ] as [$minimum, $maximum]) {
                if ($this->filled($minimum) && $this->filled($maximum)
                    && (int) $this->input($maximum) < (int) $this->input($minimum)) {
                    $validator->errors()->add($maximum, "The {$maximum} must be greater than or equal to {$minimum}.");
                }
            }
        }];
    }
}
