<?php

namespace App\Http\Requests\OrganizerPackage;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicOrganizerPackageListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'group' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(config('subscription_packages.groups', []))),
            ],
        ];
    }
}
