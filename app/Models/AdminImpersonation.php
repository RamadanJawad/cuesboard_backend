<?php

namespace App\Models;

use App\Models\Organizer\Organizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminImpersonation extends Model
{
    protected $fillable = [
        'admin_user_id', 'target_user_id', 'target_organizer_id', 'exchange_code_hash', 'access_token_id',
        'expires_at', 'session_expires_at', 'consumed_at', 'revoked_at',
    ];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'session_expires_at' => 'datetime', 'consumed_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    public function targetOrganizer(): BelongsTo
    {
        return $this->belongsTo(Organizer::class, 'target_organizer_id');
    }
}
