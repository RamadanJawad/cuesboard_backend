<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPackage extends Model
{
    protected $fillable = [
        'group_key',
        'name',
        'description',
        'price',
        'duration_unit',
        'duration_value',
        'number_of_competitions',
        'max_players_per_competition',
        'allow_multiple_scoreboard_devices',
        'is_set_score_after_match_completed',
        'allow_use_customize_bracket_seed',
        'is_trial',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'duration_value' => 'integer',
            'number_of_competitions' => 'integer',
            'max_players_per_competition' => 'integer',
            'allow_multiple_scoreboard_devices' => 'boolean',
            'is_set_score_after_match_completed' => 'boolean',
            'allow_use_customize_bracket_seed' => 'boolean',
            'is_trial' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
