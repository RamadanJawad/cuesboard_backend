<?php

namespace App\Http\Requests\Venue;

class UpdateVenueRequest extends VenueRequest
{
    public function rules(): array
    {
        return $this->venueRules(true);
    }
}
