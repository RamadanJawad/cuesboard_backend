<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;

class AdminPlayerVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->type, ['admin', 'management'], true)
            && $this->user()?->status === 'ACTIVE';
    }

    public function rules(): array
    {
        return [];
    }
}
