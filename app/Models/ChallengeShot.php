<?php

namespace App\Models;

use App\Models\Player\Player;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChallengeShot extends Model
{
    protected $fillable = [
        'challenge_match_id', 'idempotency_key', 'player_id', 'shot_number', 'visit_number',
        'shot_type', 'shot_result', 'ball_types', 'balls_potted', 'points_awarded', 'is_foul',
    ];

    protected function casts(): array
    {
        return [
            'ball_types' => 'array', 'shot_number' => 'integer', 'visit_number' => 'integer',
            'balls_potted' => 'integer', 'points_awarded' => 'integer', 'is_foul' => 'boolean',
        ];
    }

    public function unit(): BelongsTo { return $this->belongsTo(ChallengeMatch::class, 'challenge_match_id'); }
    public function player(): BelongsTo { return $this->belongsTo(Player::class); }
}
