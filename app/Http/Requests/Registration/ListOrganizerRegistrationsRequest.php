<?php

namespace App\Http\Requests\Registration;

use App\Models\Registration\CompetitionRegistration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListOrganizerRegistrationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(CompetitionRegistration::STATUSES)],
            'type' => ['sometimes', Rule::in(['tournament', 'league'])],
            'competition_id' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:100'],
            'sort' => ['sometimes', Rule::in(['created_at', '-created_at'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'return_all' => ['sometimes', 'boolean'],
        ];
    }
}
