<?php

namespace App\Http\Resources\Organizer;

use App\Http\Resources\CountryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'is_organizer' => (bool) $this->user?->is_organizer,
            'organizer_profile_complete' => (bool) $this->user?->organizer_profile_complete,
            'timezone' => $this->whenLoaded('user', fn () => $this->user?->timezone),
            'country_id' => $this->country_id,
            'country' => $this->country
                ? (new CountryResource($this->country))->resolve()
                : null,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'logo' => $this->logo,
            'tournaments' => $this->tournaments ?? 0,
            'leagues' => $this->leagues ?? 0,
            'established_at' => $this->established_at,
            'venues_count' => $this->venues_count ?? $this->venues()->count(),
            'matches_count' => null,
            'join_requests_count' => null,
        ];
    }
}
