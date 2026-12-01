<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VerificationCodeRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public ?string $email = null,
        public ?string $code = null,
    ) {}
}
