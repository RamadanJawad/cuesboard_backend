<?php

namespace App\Http\Controllers\Api\Matches;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\PublicMatchGameLogRequest;
use App\Http\Resources\Matches\PublicMatchDetailsResource;
use App\Http\Resources\Matches\PublicMatchShotResource;
use App\Http\Resources\PaginationResource;
use App\Services\Matches\PublicMatchReadService;
use Illuminate\Support\Facades\Response;

class PublicMatchDetailsController extends Controller
{
    public function __construct(private readonly PublicMatchReadService $service) {}

    public function show(int $match)
    {
        $details = $this->service->details($match);

        return Response::successResponse(
            (new PublicMatchDetailsResource($details))->resolve(request()),
            'Match details retrieved successfully',
        );
    }

    public function gameLog(PublicMatchGameLogRequest $request, int $match)
    {
        $shots = $this->service->gameLogForMatch($match, $request->validated());

        return Response::successResponse(
            (new PaginationResource($shots, PublicMatchShotResource::class))->resolve($request),
            'Match shot history retrieved successfully',
        );
    }
}
