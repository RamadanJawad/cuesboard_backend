<?php

namespace App\Models\Venue;

use App\Models\Competition\Competition;
use App\Models\Matches\CompetitionMatch;
use App\Models\Organizer\Organizer;
use App\Models\Regions\Country;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;

class Venue extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'country_id',
        'name',
        'city',
        'address',
        'table_count',
        'contact_person',
        'contact_number',
        'image',
        'notes',
        'latitude',
        'longitude',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'table_count' => 'integer',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    protected function image(): Attribute
    {
        return new Attribute(
            get: fn (?string $value): ?string => $value ? url('uploads/'.$value) : null,
            set: fn ($value) => $value instanceof UploadedFile
                ? $value->store('venues', 'uploads')
                : $value,
        );
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function competitions(): BelongsToMany
    {
        return $this->belongsToMany(Competition::class, 'competition_venues');
    }

    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class);
    }
}
