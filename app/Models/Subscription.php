<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Organizer\Organizer;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'organizer_id',
        'number_of_competitions',
        'number_of_used_competitions',
        'max_players_per_competition',
        'allow_multiple_scoreboard_devices',
        'is_set_score_after_match_completed',
        'allow_use_customize_bracket_seed',
        'subscription_package_id',
        'status',
        'package_price',
        'started_at',
        'expires_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'number_of_competitions' => 'integer',
            'number_of_used_competitions' => 'integer',
            'max_players_per_competition' => 'integer',
            'allow_multiple_scoreboard_devices' => 'boolean',
            'is_set_score_after_match_completed' => 'boolean',
            'allow_use_customize_bracket_seed' => 'boolean',
            'package_price' => 'decimal:2',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeEffective(Builder $query): Builder
    {
        return $query->whereIn('status', ['active', 'trialing'])
            ->where(fn ($q) => $q->whereNull('started_at')->orWhere('started_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackage::class, 'subscription_package_id');
    }
}
