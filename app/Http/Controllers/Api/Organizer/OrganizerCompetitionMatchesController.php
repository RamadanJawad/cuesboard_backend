<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\ListOrganizerInProgressOrUnscheduledMatchesRequest;
use App\Http\Requests\Matches\ListOrganizerMatchesRequest;
use App\Http\Resources\Matches\OrganizerCompetitionMatchesResource;
use App\Http\Resources\Matches\CompetitionMatchResource;
use App\Http\Resources\Matches\OrganizerMatchListResource;
use App\Http\Resources\PaginationResource;
use App\Models\Competition\Competition;
use App\Services\Matches\OrganizerCompetitionMatchesService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class OrganizerCompetitionMatchesController extends Controller
{
    public function __construct(private readonly OrganizerCompetitionMatchesService $service)
    {
    }

    public function upcoming(ListOrganizerInProgressOrUnscheduledMatchesRequest $request)
    {
        $matches = $this->service->listUpcomingAndUnscheduled(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new PaginationResource($matches, CompetitionMatchResource::class))->resolve($request),
            'Organizer upcoming and unscheduled matches retrieved successfully',
        );
    }

    public function all(ListOrganizerMatchesRequest $request)
    {
        $matches = $this->service->listAllForOrganizer(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new PaginationResource($matches, OrganizerMatchListResource::class))->resolve($request),
            'Organizer matches retrieved successfully',
        );
    }

    public function inProgressOrUnscheduled(ListOrganizerInProgressOrUnscheduledMatchesRequest $request)
    {
        $matches = $this->service->listInProgressAndUnscheduled(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new PaginationResource($matches, CompetitionMatchResource::class))->resolve($request),
            'Organizer in-progress and unscheduled matches retrieved successfully',
        );
    }

    public function index(Request $request, Competition $competition)
    {
        $competition = $this->service->getForOrganizer($request->user(), $competition);

        return Response::successResponse(
            (new OrganizerCompetitionMatchesResource($competition))->resolve($request),
            'Organizer competition matches retrieved successfully',
        );
    }
}
