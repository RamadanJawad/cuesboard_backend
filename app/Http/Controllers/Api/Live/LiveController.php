<?php

namespace App\Http\Controllers\Api\Live;

use App\Http\Controllers\Controller;
use App\Http\Requests\Live\ListLiveHistoryRequest;
use App\Http\Requests\Live\ListLiveTournamentMatchesRequest;
use App\Http\Requests\Live\ListLiveTournamentsRequest;
use App\Http\Resources\Live\LiveGameLogResource;
use App\Http\Resources\Live\LiveHeadToHeadMatchResource;
use App\Http\Resources\Live\LiveMatchDetailResource;
use App\Http\Resources\Live\LiveMatchPreviewResource;
use App\Http\Resources\Live\LiveTournamentResource;
use App\Http\Resources\PaginationResource;
use App\Services\Live\LiveMatchService;
use App\Services\Live\LiveTournamentService;
use Illuminate\Support\Facades\Response;

class LiveController extends Controller
{
    public function __construct(
        private readonly LiveTournamentService $tournaments,
        private readonly LiveMatchService $matches,
    ) {}

    public function tournaments(ListLiveTournamentsRequest $request)
    {
        $paginator = $this->tournaments->list($request->validated());
        $lastPage = $paginator->total() === 0 ? 0 : $paginator->lastPage();
        $data = [
            'total' => $paginator->total(),
            'count' => $paginator->count(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'total_pages' => $lastPage,
            'last_page' => $lastPage,
            'data' => LiveTournamentResource::collection($paginator)->resolve($request),
        ];

        return Response::successResponse(
            $data,
            'Live tournaments retrieved successfully',
        );
    }

    public function tournamentMatches(ListLiveTournamentMatchesRequest $request, int $competition)
    {
        $paginator = $this->tournaments->listMatchesForTournament($competition, $request->validated());
        $lastPage = $paginator->total() === 0 ? 0 : $paginator->lastPage();
        $data = [
            'total' => $paginator->total(),
            'count' => $paginator->count(),
            'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(),
            'total_pages' => $lastPage,
            'last_page' => $lastPage,
            'data' => LiveMatchPreviewResource::collection($paginator)->resolve($request),
        ];

        return Response::successResponse($data, 'Live tournament matches retrieved successfully');
    }

    public function show(int $match)
    {
        $liveMatch = $this->matches->findPublicLive($match);
        $liveMatch->setAttribute('statistics', $this->matches->statistics($liveMatch));

        return Response::successResponse(
            (new LiveMatchDetailResource($liveMatch))->resolve(request()),
            'Live match retrieved successfully',
        );
    }

    public function gameLog(ListLiveHistoryRequest $request, int $match)
    {
        $liveMatch = $this->matches->findPublicLive($match);
        $paginator = $this->matches->gameLog($liveMatch, (int) $request->validated('per_page', 20));

        return Response::successResponse(
            (new PaginationResource($paginator, LiveGameLogResource::class))->resolve($request),
            'Live match game log retrieved successfully',
        );
    }

    public function headToHead(ListLiveHistoryRequest $request, int $match)
    {
        $liveMatch = $this->matches->findPublicLive($match);
        $result = $this->matches->headToHead($liveMatch, (int) $request->validated('per_page', 10));

        $result['history'] = (new PaginationResource($result['history'], LiveHeadToHeadMatchResource::class))->resolve($request);

        return Response::successResponse($result, 'Live match head-to-head retrieved successfully');
    }
}
