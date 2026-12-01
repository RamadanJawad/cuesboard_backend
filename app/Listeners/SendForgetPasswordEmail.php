<?php

namespace App\Listeners;

use App\Events\ForgetPasswordRequested;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

class SendForgetPasswordEmail implements ShouldQueue
{
    public function handle(ForgetPasswordRequested $event): void
    {
        Mail::send(['html' => 'emails.forget-password', 'text' => 'emails.text.forget-password'], [
            'user' => $event->user,
            'code' => $event->code,
        ], function ($message) use ($event) {
            $message->to($event->user->email)
                ->subject('Reset your Cuesboard password');
        });
    }
}
