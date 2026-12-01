<?php

namespace App\Http\Requests\CompetitionInvitation;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendCompetitionInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->where('type', 'user')
                    ->where('status', 'ACTIVE')
                    ->whereNull('deleted_at')),
            ],
        ];
    }
}
