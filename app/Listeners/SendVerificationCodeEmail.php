<?php

namespace App\Listeners;

use App\Events\VerificationCodeRequested;
use App\Mail\VerificationCodeMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

class SendVerificationCodeEmail implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public function handle(VerificationCodeRequested $event): void
    {
        $user = $event->user;
        $email = $event->email ?? $user->email;
        $code = $event->code ?? $user->verification_code;

        Mail::to($email)->send(new VerificationCodeMail($code, $event->email !== null));
    }
}
