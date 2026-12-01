<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'user_id' => $this->user_id, 'organizer_id' => $this->organizer_id,
            'subscription_package_id' => $this->subscription_package_id, 'status' => $this->status,
            'package_price' => $this->package_price, 'started_at' => $this->started_at, 'expires_at' => $this->expires_at,
            'number_of_competitions' => $this->number_of_competitions, 'number_of_used_competitions' => $this->number_of_used_competitions,
            'remaining_competitions' => $this->number_of_competitions === null || $this->number_of_used_competitions === null ? null : max(0, $this->number_of_competitions - $this->number_of_used_competitions),
            'max_players_per_competition' => $this->max_players_per_competition,
            'allow_multiple_scoreboard_devices' => $this->allow_multiple_scoreboard_devices,
            'is_set_score_after_match_completed' => $this->is_set_score_after_match_completed,
            'allow_use_customize_bracket_seed' => $this->allow_use_customize_bracket_seed,
        ];
    }
}
