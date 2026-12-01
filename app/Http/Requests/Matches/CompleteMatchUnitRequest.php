<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteMatchUnitRequest extends FormRequest
{
    public function authorize(): bool { return (bool) $this->user()?->is_organizer && $this->user()->organizer()->exists(); }
    public function rules(): array
    {
        return [
            'winner_id' => ['required', 'integer', Rule::exists('players', 'id')],
            'win_reason' => ['nullable', 'string', 'max:255'],
            'finish_type' => ['sometimes', 'nullable', Rule::in(['break_and_run', 'runout'])],
        ];
    }
}
