<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;

/** Approved competition roster entry; unlike global player resources this may be a placeholder. */
class CompetitionParticipantResource extends LeaguePlayerResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'is_placeholder' => (bool) $this->resource->is_placeholder,
        ];
    }
}
