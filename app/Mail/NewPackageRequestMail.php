<?php

namespace App\Mail;

use App\Models\PackageRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewPackageRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly PackageRequest $packageRequest) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cuesboard | New package request #'.$this->packageRequest->id);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.new-package-request',
            text: 'emails.text.new-package-request',
            with: [
                'record' => $this->packageRequest,
                'snapshot' => $this->packageRequest->package_snapshot,
                'requestUrl' => route('admin.package-requests.show', $this->packageRequest),
            ],
        );
    }
}
