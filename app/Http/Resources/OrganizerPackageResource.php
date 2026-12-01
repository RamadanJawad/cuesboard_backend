<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizerPackageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group_key' => $this->group_key,
            'group_label' => config('subscription_packages.groups.'.$this->group_key, $this->group_key),
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'currency' => 'USD',
            'duration_unit' => $this->duration_unit,
            'duration_value' => $this->duration_value,
            'is_trial' => $this->is_trial,
            'number_of_competitions' => $this->number_of_competitions,
            'max_players_per_competition' => $this->max_players_per_competition,
            'allow_multiple_scoreboard_devices' => $this->allow_multiple_scoreboard_devices,
            'is_set_score_after_match_completed' => $this->is_set_score_after_match_completed,
            'allow_use_customize_bracket_seed' => $this->allow_use_customize_bracket_seed,
            'sort_order' => $this->sort_order,
        ];
    }
}
