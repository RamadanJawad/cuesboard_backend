<?php

namespace App\Http\Resources\Competition;

use Illuminate\Http\Request;

/** Mutation-only competition response with its resulting approved roster. */
class CompetitionMutationResource extends CompetitionDetailResource
{
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'participants' => $this->resource->getAttribute('mutation_participants') ?? [],
        ];
    }
}
