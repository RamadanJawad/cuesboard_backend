<?php

namespace App\Models\Registration;

use App\Models\Competition\Competition;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CompetitionRegistration extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAYMENT_LINK_SENT = 'payment_link_sent';
    public const STATUS_PAYMENT_UNDER_REVIEW = 'payment_under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_PAYMENT_REJECTED = 'payment_rejected';
    public const SOURCE_PLAYER = 'player';
    public const SOURCE_ORGANIZER_DIRECT = 'organizer_direct';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAYMENT_LINK_SENT,
        self::STATUS_PAYMENT_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_PAYMENT_REJECTED,
    ];

    public const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAYMENT_LINK_SENT,
        self::STATUS_PAYMENT_UNDER_REVIEW,
        self::STATUS_APPROVED,
    ];

    protected $fillable = [
        'competition_id',
        'user_id',
        'notes',
        'status',
        'registration_source',
        'payment_method',
        'payment_waived_at',
        'payment_waived_by',
        'payment_instructions',
        'payment_instructions_sent_at',
        'payment_instructions_sent_by',
        'payment_rejection_reason',
        'cash_received_at',
        'cash_received_by',
        'payment_link',
        'payment_link_prepared_at',
        'payment_link_sent_at',
        'payment_link_sent_by',
        'entry_fee_amount',
        'currency',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'reviewed_at',
        'reviewed_by',
    ];

    protected $hidden = ['active_slot'];

    protected function casts(): array
    {
        return [
            'entry_fee_amount' => 'decimal:2',
            'payment_waived_at' => 'datetime',
            'payment_link_prepared_at' => 'datetime',
            'payment_instructions' => 'array',
            'payment_instructions_sent_at' => 'datetime',
            'cash_received_at' => 'datetime',
            'payment_link_sent_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function paymentWaiverActor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_waived_by');
    }

    public function paymentLinkSender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_link_sent_by');
    }

    public function paymentProof(): HasOne
    {
        return $this->hasOne(RegistrationPaymentProof::class, 'registration_id')->latestOfMany('id');
    }

    public function paymentProofAttempts(): HasMany
    {
        return $this->hasMany(RegistrationPaymentProof::class, 'registration_id')->orderBy('id');
    }

    public function paymentMethodHistory(): HasMany
    {
        return $this->hasMany(RegistrationPaymentMethodHistory::class, 'registration_id')
            ->orderBy('created_at')->orderBy('id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(RegistrationStatusHistory::class, 'registration_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
