<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\ListCompetitionRegistrationsRequest;
use App\Http\Requests\Registration\ListOrganizerRegistrationsRequest;
use App\Http\Requests\Registration\PreparePaymentLinkRequest;
use App\Http\Requests\Registration\PreparePaymentInstructionsRequest;
use App\Http\Requests\Registration\ReviewRegistrationRequest;
use App\Http\Resources\PaginationResource;
use App\Http\Resources\Registration\RegistrationDetailResource;
use App\Http\Resources\Registration\RegistrationListResource;
use App\Services\Registration\CompetitionRegistrationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class OrganizerCompetitionRegistrationController extends Controller
{
    public function __construct(private readonly CompetitionRegistrationService $registrationService) {}

    public function indexAll(ListOrganizerRegistrationsRequest $request)
    {
        $registrations = $this->registrationService->listAllForOrganizer(
            $request->user(),
            $request->validated(),
        );
        $data = $registrations instanceof Collection
            ? [
                'total' => $registrations->count(),
                'count' => $registrations->count(),
                'data' => RegistrationListResource::collection($registrations)->resolve($request),
            ]
            : (new PaginationResource($registrations, RegistrationListResource::class))->resolve($request);

        return Response::successResponse($data, 'Organizer registrations retrieved successfully');
    }

    public function index(ListCompetitionRegistrationsRequest $request, int $competition)
    {
        $registrations = $this->registrationService->listForOrganizer(
            $request->user(),
            $competition,
            $request->validated(),
        );
        $pagination = (new PaginationResource($registrations, RegistrationListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Competition registrations retrieved successfully');
    }

    public function show(Request $request, int $registration)
    {
        $result = $this->registrationService->getForOrganizer($request->user(), $registration);

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Competition registration retrieved successfully',
        );
    }

    public function preparePaymentLink(PreparePaymentLinkRequest $request, int $registration)
    {
        $result = $this->registrationService->preparePaymentLink(
            $request->user(),
            $registration,
            $request->validated('payment_link'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Payment link issued successfully',
        );
    }

    public function approve(Request $request, int $registration)
    {
        $result = $this->registrationService->approveRegistration($request->user(), $registration);

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Competition registration approved successfully',
        );
    }

    public function preparePaymentInstructions(PreparePaymentInstructionsRequest $request, int $registration)
    {
        $result = $this->registrationService->preparePaymentInstructions(
            $request->user(), $registration, $request->validated(),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Payment instructions issued successfully',
        );
    }

    public function confirmCashReceipt(Request $request, int $registration)
    {
        $result = $this->registrationService->confirmCashReceipt($request->user(), $registration);

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Cash receipt confirmed successfully',
        );
    }

    public function reject(ReviewRegistrationRequest $request, int $registration)
    {
        $result = $this->registrationService->rejectRegistration(
            $request->user(),
            $registration,
            $request->validated('reason'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Competition registration rejected successfully',
        );
    }

    public function rejectPayment(ReviewRegistrationRequest $request, int $registration)
    {
        $result = $this->registrationService->rejectPaymentProof(
            $request->user(),
            $registration,
            $request->validated('reason'),
        );

        return Response::successResponse(
            (new RegistrationDetailResource($result, organizerView: true))->resolve($request),
            'Payment proof rejected successfully',
        );
    }
}
