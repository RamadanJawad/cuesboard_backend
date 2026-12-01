<?php

namespace App\Models\Organizer;

use App\Models\Competition\Competition;
use App\Models\Article\Article;
use App\Models\Regions\Country;
use App\Models\Venue\Venue;
use App\Models\User;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;

class Organizer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'country_id',
        'name',
        'email',
        'phone',
        'logo',
        'tournaments',
        'leagues',
        'established_at',
        'admin_blocked',
    ];

    protected function casts(): array
    {
        return [
            'tournaments' => 'integer',
            'leagues' => 'integer',
            'established_at' => 'integer',
            'admin_blocked' => 'boolean',
        ];
    }

    protected function logo(): Attribute
    {
        return new Attribute(
            get: fn (?string $value): ?string => $value ? url('uploads/'.$value) : null,
            set: fn ($value) => $value instanceof UploadedFile
                ? $value->store('organizers', 'uploads')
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

    public function venues(): HasMany
    {
        return $this->hasMany(Venue::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function competitions(): HasMany
    {
        return $this->hasMany(Competition::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
