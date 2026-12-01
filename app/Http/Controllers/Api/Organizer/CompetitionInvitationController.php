<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompetitionInvitation\ListCompetitionInvitablePlayersRequest;
use App\Http\Requests\CompetitionInvitation\ListCompetitionInvitationsRequest;
use App\Http\Requests\CompetitionInvitation\SendCompetitionInvitationRequest;
use App\Http\Resources\CompetitionInvitation\CompetitionInvitationResource;
use App\Http\Resources\CompetitionInvitation\InvitablePlayerResource;
use App\Http\Resources\PaginationResource;
use App\Services\Competition\CompetitionInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class CompetitionInvitationController extends Controller
{
    public function __construct(private readonly CompetitionInvitationService $invitationService)
    {
    }

    public function invitablePlayers(ListCompetitionInvitablePlayersRequest $request, int $competition)
    {
        $players = $this->invitationService->listInvitablePlayers(
            $request->user(),
            $competition,
            $request->validated(),
        );

        return Response::successResponse(
            (new PaginationResource($players, InvitablePlayerResource::class))->resolve($request),
            'Invitable Players retrieved successfully',
        );
    }

    public function store(SendCompetitionInvitationRequest $request, int $competition)
    {
        $invitation = $this->invitationService->sendInvitation(
            $request->user(),
            $competition,
            (int) $request->validated('user_id'),
        );

        return Response::successResponse(
            (new CompetitionInvitationResource($invitation))->resolve($request),
            'Competition invitation created successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function index(ListCompetitionInvitationsRequest $request, int $competition)
    {
        $invitations = $this->invitationService->listForOrganizer(
            $request->user(),
            $competition,
            $request->validated(),
        );

        return Response::successResponse(
            (new PaginationResource($invitations, CompetitionInvitationResource::class))->resolve($request),
            'Competition invitations retrieved successfully',
        );
    }

    public function destroy(Request $request, int $competition, int $invitation)
    {
        $this->invitationService->revokeInvitation($request->user(), $competition, $invitation);

        return Response::successResponse(null, 'Competition invitation revoked successfully');
    }
}
