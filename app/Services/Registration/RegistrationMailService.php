<?php

namespace App\Services\Registration;

use App\Mail\RegistrationPaymentLinkMail;
use App\Models\Registration\CompetitionRegistration;
use Illuminate\Support\Facades\Mail;

class RegistrationMailService
{
    public function sendPaymentLink(CompetitionRegistration $registration): void
    {
        $registration->loadMissing([
            'user:id,name,email',
            'user.player:id,user_id,full_name',
            'competition:id,name',
        ]);

        Mail::to($registration->user->email)->send(new RegistrationPaymentLinkMail($registration));
    }
}
