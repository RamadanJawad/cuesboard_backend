<?php

namespace App\Models\Registration;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistrationPaymentProof extends Model
{
    protected $fillable = [
        'registration_id',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'submitted_at',
        'attempt_number',
        'rejected_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'submitted_at' => 'datetime',
            'rejected_at' => 'datetime',
            'attempt_number' => 'integer',
        ];
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CompetitionRegistration::class, 'registration_id');
    }
}
