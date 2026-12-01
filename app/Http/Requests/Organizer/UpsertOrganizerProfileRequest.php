<?php

namespace App\Http\Requests\Organizer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertOrganizerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $organizer = $this->user()->organizer;
        // Existing values satisfy onboarding requirements; only missing fields must be supplied.
        $required = fn (string $field) => $organizer && $organizer->getRawOriginal($field) !== null && $organizer->getRawOriginal($field) !== '' ? 'sometimes' : 'required';

        return [
            'country_id' => [$required('country_id'), 'integer', Rule::exists('countries', 'id')],
            'name' => [$required('name'), 'string', 'max:255'],
            'email' => [$required('email'), 'email', 'max:255'],
            'phone' => [$required('phone'), 'string', 'max:50'],
            'logo' => [
                $required('logo'),
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'established_at' => [$required('established_at'), 'integer', 'digits:4', 'between:1800,'.now()->year],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
        ];
    }
}
