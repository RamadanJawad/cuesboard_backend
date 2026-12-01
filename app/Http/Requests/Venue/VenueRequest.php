<?php

namespace App\Http\Requests\Venue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

abstract class VenueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function venueRules(bool $partial): array
    {
        $required = $partial ? ['sometimes', 'required'] : ['required'];
        $optional = $partial ? ['sometimes', 'nullable'] : ['nullable'];

        return [
            'country_id' => [...$required, 'integer', Rule::exists('countries', 'id')],
            'name' => [...$required, 'string', 'max:255'],
            'city' => [...$required, 'string', 'max:255'],
            'address' => [...$required, 'string', 'max:1000'],
            'table_count' => [...$required, 'integer', 'min:1'],
            'contact_person' => [...$optional, 'string', 'max:255'],
            'contact_number' => [...$optional, 'string', 'max:50'],
            'image' => [...$optional, 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'notes' => [...$optional, 'string', 'max:10000'],
            'latitude' => [...$optional, 'numeric', 'between:-90,90'],
            'longitude' => [...$optional, 'numeric', 'between:-180,180'],
            'is_active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $data = $this->validationData();
            $latitudeProvided = array_key_exists('latitude', $data);
            $longitudeProvided = array_key_exists('longitude', $data);

            if (!$latitudeProvided && !$longitudeProvided) {
                return;
            }

            $coordinatesArePaired = $latitudeProvided
                && $longitudeProvided
                && (($data['latitude'] === null) === ($data['longitude'] === null));

            if (!$coordinatesArePaired) {
                $validator->errors()->add(
                    'latitude',
                    'Latitude and longitude must be provided or cleared together.',
                );
                $validator->errors()->add(
                    'longitude',
                    'Latitude and longitude must be provided or cleared together.',
                );
            }
        }];
    }
}
