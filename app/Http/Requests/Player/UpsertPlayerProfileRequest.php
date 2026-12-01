<?php

namespace App\Http\Requests\Player;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpsertPlayerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'full_name'      => ['sometimes', 'nullable', 'string', 'max:255'],
            'country_id'     => ['sometimes', 'nullable', 'integer', Rule::exists('countries', 'id')],
            'city'           => ['sometimes', 'nullable', 'string', 'max:255'],
            'playing_status' => ['sometimes', 'nullable', Rule::in(['pro', 'semi-pro', 'amateur'])],
            'birthdate'      => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'gender'         => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'bio'            => ['sometimes', 'nullable', 'string', 'max:5000'],
            'quote'          => ['sometimes', 'nullable', 'string', 'max:500'],
            'disciplines'    => ['sometimes', 'array', 'max:20'],
            'disciplines.*'  => ['required', 'integer', 'distinct', Rule::in(array_column(config('disciplines'), 'id'))],
            'website'        => ['sometimes', 'nullable', 'url', 'max:2048'],
            'facebook'       => ['sometimes', 'nullable', 'url', 'max:2048'],
            'instagram'      => ['sometimes', 'nullable', 'url', 'max:2048'],
            'youtube'        => ['sometimes', 'nullable', 'url', 'max:2048'],
            'image'          => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cover'          => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
