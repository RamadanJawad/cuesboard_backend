<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Services\Challenges\ChallengeScoringAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ChallengeScoringAccessController extends Controller
{
    public function __construct(private readonly ChallengeScoringAccessService $service) {}

    public function show(Request $request, Challenge $challenge)
    {
        return Response::successResponse(
            $this->service->state($request->user(), $challenge),
            'Challenge scoring access state retrieved successfully',
        );
    }

    public function store(Request $request, Challenge $challenge)
    {
        $issued = $this->service->generate($request->user(), $challenge);
        return Response::successResponse([
            ...$this->service->state($request->user(), $challenge),
            'url' => $issued['url'],
        ], 'Challenge scoring link generated successfully', 201);
    }

    public function revoke(Request $request, Challenge $challenge)
    {
        return Response::successResponse(
            $this->service->revoke($request->user(), $challenge),
            'Challenge scoring link revoked successfully',
        );
    }

    public function regenerate(Request $request, Challenge $challenge)
    {
        $issued = $this->service->regenerate($request->user(), $challenge);
        return Response::successResponse([
            ...$this->service->state($request->user(), $challenge),
            'url' => $issued['url'],
        ], 'Challenge scoring link regenerated successfully', 201);
    }
}
