<?php

namespace App\Http\Requests\Matches;

use Illuminate\Foundation\Http\FormRequest;

class ListOrganizerInProgressOrUnscheduledMatchesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_organizer
            && $this->user()->organizer()->exists();
    }

    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
