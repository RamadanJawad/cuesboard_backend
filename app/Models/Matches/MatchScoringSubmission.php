<?php

namespace App\Models\Matches;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MatchScoringSubmission extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'match_id', 'match_scoring_access_id', 'actor_user_id', 'idempotency_scope', 'idempotency_key', 'action_type',
        'previous_player_1_score', 'previous_player_2_score', 'new_player_1_score', 'new_player_2_score',
        'score_revision', 'adjustments', 'created_at',
    ];

    protected function casts(): array
    {
        return ['adjustments' => 'array', 'created_at' => 'datetime'];
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(CompetitionMatch::class, 'match_id');
    }

    public function scoringAccess(): BelongsTo
    {
        return $this->belongsTo(MatchScoringAccess::class, 'match_scoring_access_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
