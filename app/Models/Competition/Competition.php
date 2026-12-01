<?php

namespace App\Models\Competition;

use App\Models\Organizer\Organizer;
use App\Models\Subscription;
use App\Models\Matches\CompetitionMatch;
use App\Models\Registration\CompetitionRegistration;
use App\Models\Regions\Country;
use App\Models\Venue\Venue;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;

class Competition extends Model
{
    public const PAYMENT_METHOD_ONLINE_LINK = 'online_payment_link';
    public const PAYMENT_METHOD_CASH = 'cash';
    public const PAYMENT_METHOD_BANK_TRANSFER = 'bank_transfer';
    public const PAYMENT_METHODS = [
        self::PAYMENT_METHOD_ONLINE_LINK,
        self::PAYMENT_METHOD_CASH,
        self::PAYMENT_METHOD_BANK_TRANSFER,
    ];

    protected $fillable = [
        'organizer_id', 'subscription_id', 'idempotency_key', 'type', 'name', 'description', 'cover', 'country_id', 'city',
        'visibility', 'status', 'process_status', 'is_featured', 'game_type', 'discipline', 'ruleset', 'format',
        'win_condition_type', 'race_to', 'best_of', 'scoring_options',
        'win_bracket_current_round', 'lose_bracket_current_round',
        'rounds', 'points_system', 'handicap', 'division', 'break_format', 'max_players',
        'start_date', 'end_date', 'registration_start_date', 'registration_deadline',
        'timezone', 'check_in_time', 'first_match_time', 'last_match_time', 'checkout_time',
        'estimated_match_value', 'estimated_match_type',
        'registration_type', 'approval_required', 'entry_fee', 'prize_pool', 'currency', 'accepted_payment_methods',
        'prize_notes', 'refund_policy', 'player_requirements', 'rules', 'dress_type',
        'welcome_message', 'contact_email', 'whatsapp', 'support_contact', 'stream_url', 'social_links',
        'season_name', 'match_days', 'match_frequency', 'break_weeks', 'primary_venue_id',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'points_system'           => 'array',
            'accepted_payment_methods' => 'array',
            'scoring_options'         => 'array',
            'social_links'            => 'array',
            'match_days'              => 'array',
            'handicap'                => 'boolean',
            'is_featured'             => 'boolean',
            'is_match_generated'      => 'boolean',
            'approval_required'       => 'boolean',
            'race_to'                 => 'integer',
            'best_of'                 => 'integer',
            'rounds'                  => 'integer',
            'max_players'             => 'integer',
            'estimated_match_value'   => 'integer',
            'break_weeks'             => 'integer',
            'entry_fee'               => 'decimal:2',
            'prize_pool'              => 'decimal:2',
            'published_at'            => 'datetime',
            'start_date'              => 'date:Y-m-d',
            'end_date'                => 'date:Y-m-d',
            'registration_start_date' => 'date:Y-m-d',
            'registration_deadline'   => 'date:Y-m-d',
        ];
    }

    protected function cover(): Attribute
    {
        return new Attribute(
            get: fn(?string $value): ?string => $value ? url('uploads/' . $value) : null,
            set: fn($value) => $value instanceof UploadedFile
                ? $value->store('competitions/covers', 'uploads')
                : $value,
        );
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function venues(): BelongsToMany
    {
        return $this->belongsToMany(Venue::class, 'competition_venues');
    }

    public function primaryVenue(): BelongsTo
    {
        return $this->belongsTo(Venue::class, 'primary_venue_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'competition_tag');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(CompetitionDocument::class);
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(CompetitionRegistration::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(CompetitionInvitation::class);
    }

    /** Legacy paid competitions retain the original payment-link flow. */
    public function enabledPaymentMethods(): array
    {
        if (is_array($this->accepted_payment_methods)) {
            return array_values(array_unique($this->accepted_payment_methods));
        }

        return preg_match('/[1-9]/', (string) ($this->entry_fee ?? '0.00')) === 1
            ? [self::PAYMENT_METHOD_ONLINE_LINK]
            : [];
    }

    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class);
    }
}
