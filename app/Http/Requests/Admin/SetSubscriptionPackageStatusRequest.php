<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class SetSubscriptionPackageStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->type, ['admin', 'management'], true) && $this->user()?->status === 'ACTIVE';
    }

    public function rules(): array
    {
        return ['is_active' => ['required', 'boolean']];
    }
}
