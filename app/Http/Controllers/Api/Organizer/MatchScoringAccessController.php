<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Matches\CompetitionMatch;
use App\Services\Matches\MatchScoringAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class MatchScoringAccessController extends Controller
{
    public function __construct(private readonly MatchScoringAccessService $service) {}

    public function show(CompetitionMatch $match)
    {
        return Response::successResponse(
            $this->service->state(request()->user(), $match),
            'Shared scoring access state retrieved successfully',
        );
    }

    public function store(Request $request, CompetitionMatch $match)
    {
        $issued = $this->service->generate($request->user(), $match);

        return Response::successResponse([
            ...$this->service->state($request->user(), $match),
            'url' => $issued['url'],
        ], 'Shared scoring link generated successfully', 201);
    }

    public function revoke(Request $request, CompetitionMatch $match)
    {
        return Response::successResponse(
            $this->service->revoke($request->user(), $match),
            'Shared scoring link revoked successfully',
        );
    }

    public function regenerate(Request $request, CompetitionMatch $match)
    {
        $issued = $this->service->regenerate($request->user(), $match);

        return Response::successResponse([
            ...$this->service->state($request->user(), $match),
            'url' => $issued['url'],
        ], 'Shared scoring link regenerated successfully', 201);
    }
}
