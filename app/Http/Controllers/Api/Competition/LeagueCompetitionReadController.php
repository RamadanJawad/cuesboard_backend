<?php

namespace App\Http\Controllers\Api\Competition;

use App\Http\Controllers\Controller;
use App\Http\Requests\Competition\ListLeagueDataRequest;
use App\Http\Requests\Competition\ListLeagueMatchesRequest;
use App\Http\Resources\Competition\CompetitionParticipantResource;
use App\Http\Resources\Competition\LeagueStandingResource;
use App\Http\Resources\Competition\PublicCompetitionMatchResource;
use App\Http\Resources\PaginationResource;
use App\Models\Competition\Competition;
use App\Services\Competition\LeagueCompetitionReadService;
use Illuminate\Support\Facades\Response;

class LeagueCompetitionReadController extends Controller
{
    public function __construct(private readonly LeagueCompetitionReadService $service)
    {
    }

    public function standings(ListLeagueDataRequest $request, Competition $competition)
    {
        $result = $this->service->standings($request->user(), $competition, $request->validated());

        return Response::successResponse([
            'competition' => $result['competition'],
            'standings' => (new PaginationResource($result['standings'], LeagueStandingResource::class))->resolve($request),
        ], 'League standings retrieved successfully');
    }

    public function matches(ListLeagueMatchesRequest $request, Competition $competition)
    {
        $matches = $this->service->matches($request->user(), $competition, $request->validated());

        return Response::successResponse(
            (new PaginationResource($matches, PublicCompetitionMatchResource::class))->resolve($request),
            'Competition matches retrieved successfully',
        );
    }

    public function players(ListLeagueDataRequest $request, Competition $competition)
    {
        $players = $this->service->players($request->user(), $competition, $request->validated());

        return Response::successResponse(
            (new PaginationResource($players, CompetitionParticipantResource::class))->resolve($request),
            'Competition approved Players retrieved successfully',
        );
    }
}
