<?php

namespace App\Mail;

use App\Models\Registration\CompetitionRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationPaymentLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CompetitionRegistration $registration) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cuesboard | Payment link for '.$this->registration->competition->name);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.registration-payment-link',
            text: 'emails.text.registration-payment-link',
            with: [
                'playerName' => $this->registration->user->player?->full_name ?: $this->registration->user->name,
                'competitionName' => $this->registration->competition->name,
                'paymentLink' => $this->registration->payment_link,
                'entryFeeAmount' => $this->registration->entry_fee_amount,
                'currency' => $this->registration->currency,
            ],
        );
    }
}
