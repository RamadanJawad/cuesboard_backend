<?php

namespace App\Models;

use App\Models\Player\Player;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChallengeMatch extends Model
{
    protected $table = 'challenges_matches';

    protected $fillable = [
        'challenge_id', 'unit_number', 'unit_type', 'breaker_player_id', 'player_1_points', 'player_2_points',
        'number_of_units_player_1', 'number_of_units_player_2', 'winner_id', 'status', 'win_reason',
        'started_at', 'finished_at', 'notes', 'finish_type', 'voided_at',
    ];

    protected function casts(): array
    {
        return [
            'unit_number' => 'integer', 'player_1_points' => 'integer', 'player_2_points' => 'integer',
            'number_of_units_player_1' => 'integer', 'number_of_units_player_2' => 'integer',
            'started_at' => 'datetime', 'finished_at' => 'datetime', 'voided_at' => 'datetime',
        ];
    }

    public function challenge(): BelongsTo { return $this->belongsTo(Challenge::class, 'challenge_id'); }
    public function breaker(): BelongsTo { return $this->belongsTo(Player::class, 'breaker_player_id'); }
    public function winner(): BelongsTo { return $this->belongsTo(Player::class, 'winner_id'); }
    public function shots(): HasMany { return $this->hasMany(ChallengeShot::class, 'challenge_match_id'); }
}
