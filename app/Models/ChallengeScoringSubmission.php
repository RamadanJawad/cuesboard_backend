<?php

namespace App\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChallengeScoringSubmission extends Model
{
    protected $fillable = [
        'challenge_id', 'actor_user_id', 'scoring_access_id', 'idempotency_key', 'action_type',
        'expected_score_revision', 'payload_hash', 'result_payload',
    ];

    protected function casts(): array
    {
        return ['expected_score_revision' => 'integer', 'result_payload' => 'array'];
    }

    public function challenge(): BelongsTo { return $this->belongsTo(Challenge::class); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_user_id'); }
    public function scoringAccess(): BelongsTo { return $this->belongsTo(ChallengeScoringAccess::class, 'scoring_access_id'); }
}
