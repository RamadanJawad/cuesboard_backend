<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\JoinCompetitionRequest;
use App\Http\Requests\Registration\ChangePaymentMethodRequest;
use App\Http\Requests\Registration\ListMyApprovedCompetitionsRequest;
use App\Http\Requests\Registration\ListMyRegistrationsRequest;
use App\Http\Requests\Registration\UploadPaymentProofRequest;
use App\Http\Resources\PaginationResource;
use App\Http\Resources\Registration\RegistrationDetailResource;
use App\Http\Resources\Registration\RegistrationListResource;
use App\Http\Resources\Registration\ApprovedCompetitionListResource;
use App\Services\Registration\CompetitionRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class CompetitionRegistrationController extends Controller
{
    public function __construct(private readonly CompetitionRegistrationService $registrationService) {}

    public function join(JoinCompetitionRequest $request, int $competition)
    {
        $registration = $this->registrationService->joinCompetition(
            $request->user(),
            $competition,
            $request->validated('notes'),
            $request->validated('payment_method'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($registration))->resolve($request),
            'Competition registration created successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function changePaymentMethod(ChangePaymentMethodRequest $request, int $registration)
    {
        $result = $this->registrationService->changePaymentMethod(
            $request->user(), $registration, $request->validated('payment_method'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result))->resolve($request),
            'Payment method changed successfully',
        );
    }

    public function indexMine(ListMyRegistrationsRequest $request)
    {
        $registrations = $this->registrationService->listForPlayer($request->user(), $request->validated());
        $pagination = (new PaginationResource($registrations, RegistrationListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Your competition registrations retrieved successfully');
    }

    public function indexMyApprovedCompetitions(ListMyApprovedCompetitionsRequest $request)
    {
        $competitions = $this->registrationService->listApprovedCompetitionsForPlayer(
            $request->user(),
            $request->validated(),
        );
        $pagination = (new PaginationResource($competitions, ApprovedCompetitionListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Your approved competitions retrieved successfully');
    }

    public function showMine(Request $request, int $registration)
    {
        $result = $this->registrationService->getForPlayer($request->user(), $registration);

        return Response::successResponse(
            (new RegistrationDetailResource($result))->resolve($request),
            'Competition registration retrieved successfully',
        );
    }

    public function uploadPaymentProof(UploadPaymentProofRequest $request, int $registration)
    {
        $result = $this->registrationService->submitPaymentProof(
            $request->user(),
            $registration,
            $request->file('payment_proof'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result))->resolve($request),
            'Payment proof submitted successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function showPaymentProof(Request $request, int $registration)
    {
        $proof = $this->registrationService->getPaymentProofForAuthorizedUser($request->user(), $registration);
        return $this->streamPaymentProof($proof);
    }

    public function showPaymentProofAttempt(Request $request, int $registration, int $attempt)
    {
        $proof = $this->registrationService->getPaymentProofAttemptForAuthorizedUser($request->user(), $registration, $attempt);
        return $this->streamPaymentProof($proof);
    }

    private function streamPaymentProof(\App\Models\Registration\RegistrationPaymentProof $proof)
    {
        $stream = Storage::disk('registration-private')->readStream($proof->file_path);
        abort_unless(is_resource($stream), ResponseStatus::HTTP_NOT_FOUND);
        $filename = Str::ascii(basename($proof->original_filename));
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'payment-proof';

        return response()->stream(
            static function () use ($stream): void {
                fpassthru($stream);
                if (is_resource($stream)) fclose($stream);
            },
            ResponseStatus::HTTP_OK,
            [
                'Content-Type' => $proof->mime_type,
                'Content-Length' => (string) $proof->file_size,
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
                'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Vary' => 'Authorization',
            ],
        );
    }
}
