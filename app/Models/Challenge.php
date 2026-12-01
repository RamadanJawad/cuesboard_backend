<?php

namespace App\Models;

use App\Models\Player\Player;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Challenge extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'creator_user_id', 'player_1_id', 'player_2_id', 'discipline', 'win_condition_type',
        'best_of', 'race_to', 'break_format', 'scoring_options', 'challenge_statuses', 'player_1_score',
        'player_2_score', 'score_revision', 'winner_id', 'started_at', 'completed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'best_of' => 'integer', 'race_to' => 'integer',
            'scoring_options' => 'array',
            'player_1_score' => 'integer', 'player_2_score' => 'integer', 'score_revision' => 'integer',
            'started_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'creator_user_id'); }
    public function player1(): BelongsTo { return $this->belongsTo(Player::class, 'player_1_id'); }
    public function player2(): BelongsTo { return $this->belongsTo(Player::class, 'player_2_id'); }
    public function winner(): BelongsTo { return $this->belongsTo(Player::class, 'winner_id'); }
    public function units(): HasMany { return $this->hasMany(ChallengeMatch::class, 'challenge_id'); }
    public function submissions(): HasMany { return $this->hasMany(ChallengeScoringSubmission::class, 'challenge_id'); }
    public function scoringAccess(): \Illuminate\Database\Eloquent\Relations\HasOne { return $this->hasOne(ChallengeScoringAccess::class, 'challenge_id'); }
}
