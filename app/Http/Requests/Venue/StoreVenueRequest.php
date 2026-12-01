<?php

namespace App\Http\Requests\Venue;

class StoreVenueRequest extends VenueRequest
{
    public function rules(): array
    {
        return $this->venueRules(false);
    }
}
