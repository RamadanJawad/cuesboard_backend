<?php

namespace App\Jobs;

use App\Mail\NewPackageRequestMail;
use App\Models\PackageRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class SendPackageRequestEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $packageRequestId) {}

    public function handle(): void
    {
        $request = PackageRequest::query()->with(['user', 'requestedPackage'])->findOrFail($this->packageRequestId);
        Mail::to(['support@cuesboard.com', 'Aljulandaps44@gmail.com'])->send(new NewPackageRequestMail($request));
    }
}
