<?php

namespace App\Models\Matches;

use App\Models\Player\Player;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchShot extends Model
{
    protected $fillable = [
        'match_detail_id',
        'idempotency_key',
        'player_id',
        'shot_number',
        'visit_number',
        'shot_type',
        'shot_result',
        'ball_types',
        'balls_potted',
        'points_awarded',
        'is_foul',
    ];

    protected function casts(): array
    {
        return [
            'shot_number' => 'integer',
            'visit_number' => 'integer',
            'ball_types' => 'array',
            'balls_potted' => 'integer',
            'points_awarded' => 'integer',
            'is_foul' => 'boolean',
        ];
    }

    public function detail(): BelongsTo
    {
        return $this->belongsTo(MatchDetail::class, 'match_detail_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }
}
