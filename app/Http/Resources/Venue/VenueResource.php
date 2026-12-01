<?php

namespace App\Http\Resources\Venue;

use App\Http\Resources\CountryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organizer_id' => $this->organizer_id,
            'country_id' => $this->country_id,
            'country' => $this->country
                ? (new CountryResource($this->country))->resolve()
                : null,
            'name' => $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'table_count' => $this->table_count,
            'contact_person' => $this->contact_person,
            'contact_number' => $this->contact_number,
            'image' => $this->image,
            'notes' => $this->notes,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'is_active' => $this->is_active,
            'is_default' => $this->is_default,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
