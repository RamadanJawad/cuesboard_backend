<?php

namespace App\Jobs;

use App\Services\Registration\CompetitionRegistrationService;
use App\Services\Registration\RegistrationMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendRegistrationPaymentLinkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $registrationId, public readonly ?int $senderId = null) {}

    public function handle(
        RegistrationMailService $mailService,
        CompetitionRegistrationService $registrationService,
    ): void {
        $registration = $registrationService->preparedPaymentLinkForDelivery($this->registrationId);
        if (!$registration) {
            return;
        }

        $paymentLink = $registration->payment_link;
        $mailService->sendPaymentLink($registration);
        $registrationService->markPaymentLinkEmailDelivered(
            $registration->getKey(),
            $this->senderId,
            preparedLink: $paymentLink,
        );
    }
}
