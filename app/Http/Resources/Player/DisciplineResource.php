<?php

namespace App\Http\Resources\Player;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DisciplineResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'slug' => $this->resource['slug'],
            'game_type' => $this->resource['game_type'],
            'scoring_profile' => $this->resource['scoring_profile'] ?? null,
            'ruleset' => $this->resource['ruleset'] ?? null,
        ];
    }
}
