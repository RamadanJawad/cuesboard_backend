<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompetitionInvitation\ListMyCompetitionInvitationsRequest;
use App\Http\Resources\CompetitionInvitation\MyCompetitionInvitationResource;
use App\Http\Resources\PaginationResource;
use App\Services\Competition\CompetitionInvitationService;
use App\Services\Registration\CompetitionRegistrationService;
use Illuminate\Support\Facades\Response;

class PlayerCompetitionInvitationController extends Controller
{
    public function __construct(
        private readonly CompetitionInvitationService $invitationService,
        private readonly CompetitionRegistrationService $registrationService,
    ) {
    }

    public function index(ListMyCompetitionInvitationsRequest $request)
    {
        $user = $request->user();
        $invitations = $this->invitationService->listForPlayer($user, $request->validated());

        foreach ($invitations->getCollection() as $invitation) {
            $invitation->setAttribute(
                'registration_eligibility',
                $this->registrationService->registrationAvailability($user, $invitation->competition, true, false),
            );
        }

        return Response::successResponse(
            (new PaginationResource($invitations, MyCompetitionInvitationResource::class))->resolve($request),
            'Your pending competition invitations retrieved successfully',
        );
    }
}
