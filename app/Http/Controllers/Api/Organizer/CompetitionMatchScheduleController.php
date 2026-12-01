<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\UpdateCompetitionMatchScheduleRequest;
use App\Http\Resources\Matches\CompetitionMatchResource;
use App\Models\Matches\CompetitionMatch;
use App\Services\Matches\CompetitionMatchScheduleService;
use Illuminate\Support\Facades\Response;

class CompetitionMatchScheduleController extends Controller
{
    public function __construct(private readonly CompetitionMatchScheduleService $service)
    {
    }

    public function update(UpdateCompetitionMatchScheduleRequest $request, CompetitionMatch $match)
    {
        $updatedMatch = $this->service->updateSchedule(
            $request->user(),
            $match,
            $request->validated(),
        );

        return Response::successResponse(
            (new CompetitionMatchResource($updatedMatch))->resolve($request),
            'Match schedule updated successfully',
        );
    }
}
