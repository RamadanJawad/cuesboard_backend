<?php

namespace App\Models\Player;

use App\Models\Regions\Country;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchDetail;
use App\Models\Matches\MatchShot;
use App\Models\Challenge;
use App\Models\ChallengeMatch;
use App\Models\ChallengeShot;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;

class Player extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'full_name',
        'country_id',
        'city',
        'playing_status',
        'birthdate',
        'gender',
        'bio',
        'quote',
        'disciplines',
        'website',
        'facebook',
        'instagram',
        'youtube',
        'image',
        'cover',
        'tournaments',
        'leagues',
        'wins',
        'loses',
        'international_rank',
        'cue_rank',
        'billiards_ranking',
        'admin_blocked',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date:Y-m-d',
            'disciplines' => 'array',
            'verified_at' => 'datetime',
            'unverified_at' => 'datetime',
            'admin_blocked' => 'boolean',
            'is_placeholder' => 'boolean',
            'billiards_ranking' => 'integer',
        ];
    }

    public function image(): Attribute
    {
        return new Attribute(
            get: fn (?string $value): ?string => $value ? url('uploads/'.$value) : null,
            set: fn ($value) => $value instanceof UploadedFile
                ? $value->store('players', 'uploads')
                : $value,
        );
    }

    public function cover(): Attribute
    {
        return new Attribute(
            get: fn (?string $value): ?string => $value ? url('uploads/'.$value) : null,
            set: fn ($value) => $value instanceof UploadedFile
                ? $value->store('players', 'uploads')
                : $value,
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function selectedDisciplines(): array
    {
        $options = collect(config('disciplines'))->keyBy('id');

        return collect($this->disciplines ?? [])
            ->map(fn ($id) => $options->get((int) $id))
            ->filter()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function unverifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unverified_by');
    }

    public function matchesAsPlayer1(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'player_1_id');
    }

    public function matchesAsPlayer2(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'player_2_id');
    }

    public function matchesWon(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'winner_id');
    }

    public function matchesLost(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'loser_id');
    }

    public function matchDetailsAsBreaker(): HasMany
    {
        return $this->hasMany(MatchDetail::class, 'breaker_player_id');
    }

    public function matchDetailsWon(): HasMany
    {
        return $this->hasMany(MatchDetail::class, 'winner_id');
    }

    public function matchShots(): HasMany
    {
        return $this->hasMany(MatchShot::class, 'player_id');
    }

    public function challengesAsPlayer1(): HasMany
    {
        return $this->hasMany(Challenge::class, 'player_1_id');
    }

    public function challengesAsPlayer2(): HasMany
    {
        return $this->hasMany(Challenge::class, 'player_2_id');
    }

    public function challengesWon(): HasMany
    {
        return $this->hasMany(Challenge::class, 'winner_id');
    }

    public function challengeUnitsAsBreaker(): HasMany
    {
        return $this->hasMany(ChallengeMatch::class, 'breaker_player_id');
    }

    public function challengeUnitsWon(): HasMany
    {
        return $this->hasMany(ChallengeMatch::class, 'winner_id');
    }

    public function challengeShots(): HasMany
    {
        return $this->hasMany(ChallengeShot::class, 'player_id');
    }
}
