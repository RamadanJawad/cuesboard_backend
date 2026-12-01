<?php

namespace App\Http\Requests\Competition;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListOrganizerCompetitionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['tournament', 'league'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
