<?php

namespace App\Http\Requests\Profile;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->user()->getKey();

        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'not_regex:/@placeholder\\.cuearena\\.invalid$/i',
                Rule::notIn([$this->user()->email]),
                Rule::unique('users', 'email')->withoutTrashed()->ignore($userId),
                Rule::unique('users', 'temp_email')->withoutTrashed()->ignore($userId),
            ],
        ];
    }
}
