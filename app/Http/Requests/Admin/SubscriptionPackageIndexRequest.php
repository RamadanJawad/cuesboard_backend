<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubscriptionPackageIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->type, ['admin', 'management'], true) && $this->user()?->status === 'ACTIVE';
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'group' => ['nullable', Rule::in(array_keys(config('subscription_packages.groups', [])))],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'trial' => ['nullable', Rule::in(['trial', 'regular'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
