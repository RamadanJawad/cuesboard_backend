<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\GenerateCompetitionMatchesRequest;
use App\Http\Resources\Matches\CompetitionMatchResource;
use App\Services\Matches\CompetitionMatchGenerationService;
use Illuminate\Support\Facades\Response;

class CompetitionMatchGenerationController extends Controller
{
    public function __construct(private readonly CompetitionMatchGenerationService $service)
    {
    }

    public function store(GenerateCompetitionMatchesRequest $request)
    {
        $result = $this->service->generate(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse([
            'competition_id' => $result['competition_id'],
            'schedule' => $result['schedule'],
            'matches' => CompetitionMatchResource::collection($result['matches'])->resolve(),
        ], 'Competition matches generated successfully', 201);
    }
}
