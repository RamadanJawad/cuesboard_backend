<?php

namespace App\Models\Matches;

use App\Models\Competition\Competition;
use App\Models\Player\Player;
use App\Models\Venue\Venue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CompetitionMatch extends Model
{
    protected $table = 'matches';

    protected $fillable = [
        'competition_id',
        'match_number',
        'winner_plays_against_winner_of_match_number',
        'winner_next_match_number',
        'loser_next_match_number',
        'round_number',
        'round_type',
        'bracket_side',
        'status',
        'venue_id',
        'table_number',
        'scheduled_at',
        'started_at',
        'finished_at',
        'player_1_id',
        'player_2_id',
        'is_player_2_bye',
        'player_1_source_match_id',
        'player_1_source_result',
        'player_2_source_match_id',
        'player_2_source_result',
        'player_1_score',
        'player_2_score',
        'winner_id',
        'loser_id',
    ];

    protected function casts(): array
    {
        return [
            'is_player_2_bye' => 'boolean',
            'player_1_score' => 'integer',
            'player_2_score' => 'integer',
            'score_revision' => 'integer',
            'winner_plays_against_winner_of_match_number' => 'integer',
            'winner_next_match_number' => 'integer',
            'loser_next_match_number' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function player1(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_1_id');
    }

    public function player2(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_2_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'winner_id');
    }

    public function loser(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'loser_id');
    }

    public function player1SourceMatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'player_1_source_match_id');
    }

    public function player2SourceMatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'player_2_source_match_id');
    }

    public function player1SourceDestinations(): HasMany
    {
        return $this->hasMany(self::class, 'player_1_source_match_id');
    }

    public function player2SourceDestinations(): HasMany
    {
        return $this->hasMany(self::class, 'player_2_source_match_id');
    }

    public function matchDetails(): HasMany
    {
        return $this->hasMany(MatchDetail::class, 'match_id');
    }

    public function scoringAccess(): HasOne
    {
        return $this->hasOne(MatchScoringAccess::class, 'match_id');
    }

    public function matchShots(): HasManyThrough
    {
        return $this->hasManyThrough(
            MatchShot::class,
            MatchDetail::class,
            'match_id',
            'match_detail_id',
            'id',
            'id',
        );
    }
}
