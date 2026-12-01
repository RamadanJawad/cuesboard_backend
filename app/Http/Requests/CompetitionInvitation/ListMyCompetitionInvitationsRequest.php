<?php

namespace App\Http\Requests\CompetitionInvitation;

use Illuminate\Foundation\Http\FormRequest;

class ListMyCompetitionInvitationsRequest extends FormRequest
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
        ];
    }
}
