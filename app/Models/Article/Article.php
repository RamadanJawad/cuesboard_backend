<?php

namespace App\Models\Article;

use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\User;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;

class Article extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'pending_review', 'published', 'rejected'];

    protected $fillable = [
        'organizer_id', 'article_category_id', 'title', 'slug', 'description', 'cover',
        'redirect_type', 'redirect_player_id', 'redirect_competition_id', 'is_featured',
        'status', 'submitted_at', 'reviewed_at', 'reviewed_by', 'rejection_reason', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected function cover(): Attribute
    {
        return new Attribute(
            get: fn (?string $value): ?string => $value ? url('uploads/'.$value) : null,
            set: fn ($value) => $value instanceof UploadedFile
                ? $value->store('articles', 'uploads')
                : $value,
        );
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    public function redirectPlayer(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'redirect_player_id');
    }

    public function redirectCompetition(): BelongsTo
    {
        return $this->belongsTo(Competition::class, 'redirect_competition_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
