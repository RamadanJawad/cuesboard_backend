<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class VerificationCodeMail extends Mailable
{
    public function __construct(public readonly string $code, public readonly bool $isEmailChange) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->isEmailChange ? 'Verify your new Cuesboard email' : 'Verify your Cuesboard account');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.verification', text: 'emails.text.verification');
    }
}
