<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Challenges\AdjustChallengeScoreRequest;
use App\Http\Requests\Challenges\ChallengeActionRequest;
use App\Http\Requests\Challenges\CompleteChallengeUnitRequest;
use App\Http\Requests\Challenges\CreateChallengeRequest;
use App\Http\Requests\Challenges\RecordChallengeShotRequest;
use App\Http\Requests\Challenges\StartChallengeUnitRequest;
use App\Http\Requests\Challenges\UpdateChallengeUnitScoreRequest;
use App\Models\Challenge;
use App\Models\ChallengeMatch;
use App\Services\Challenges\ChallengeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ChallengeController extends Controller
{
    public function __construct(private readonly ChallengeService $service) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:in_progress,completed,cancelled'],
            'discipline' => ['sometimes', 'string', 'max:120'],
            'player_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $paginator = $this->service->list($filters);
        $paginator->through(fn (Challenge $challenge) => $this->service->summary($challenge));
        return Response::successResponse([
            'total' => $paginator->total(), 'count' => $paginator->count(), 'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(), 'total_pages' => $paginator->lastPage(), 'data' => $paginator->items(),
        ], 'Challenges retrieved successfully');
    }

    public function mine(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'string', 'in:in_progress,completed,cancelled'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $paginator = $this->service->mine($request->user(), $filters);
        $paginator->through(fn (Challenge $challenge) => $this->service->summary($challenge, $request->user()));
        return Response::successResponse([
            'total' => $paginator->total(), 'count' => $paginator->count(), 'per_page' => $paginator->perPage(),
            'current_page' => $paginator->currentPage(), 'total_pages' => $paginator->lastPage(), 'data' => $paginator->items(),
        ], 'Your Challenges retrieved successfully');
    }

    public function store(CreateChallengeRequest $request)
    {
        $result = $this->service->create($request->user(), $request->validated());
        return Response::successResponse([
            ...$this->service->state($result['challenge'], $request->user()),
            'idempotent_replay' => $result['idempotent_replay'],
        ], $result['idempotent_replay'] ? 'Challenge creation was already committed' : 'Challenge created successfully', $result['idempotent_replay'] ? 200 : 201);
    }

    public function show(Request $request, Challenge $challenge)
    {
        return Response::successResponse($this->service->state($challenge, $request->user()), 'Challenge retrieved successfully');
    }

    public function score(Request $request, Challenge $challenge)
    {
        $state = $this->service->state($challenge, $request->user());
        return Response::successResponse([
            'challenge_id' => $state['challenge']['id'], 'score' => [
                'player_1' => $state['challenge']['player_1_score'], 'player_2' => $state['challenge']['player_2_score'],
            ], 'score_revision' => $state['challenge']['score_revision'],
            'challenge_statuses' => $state['challenge']['challenge_statuses'], 'winner_id' => $state['challenge']['winner_id'],
            'current_unit' => $state['current_unit'],
        ], 'Challenge score retrieved successfully');
    }

    public function units(Request $request, Challenge $challenge)
    {
        $state = $this->service->state($challenge, $request->user());
        return Response::successResponse(['challenge_id' => $challenge->id, 'units' => $state['history']], 'Challenge unit history retrieved successfully');
    }

    public function scoring(Request $request, Challenge $challenge)
    {
        return Response::successResponse($this->service->scoringState($request->user(), $challenge), 'Challenge scoring state retrieved successfully');
    }

    public function startUnit(StartChallengeUnitRequest $request, Challenge $challenge)
    {
        $result = $this->service->startUnit($request->user(), $challenge, $request->validated());
        return $this->mutationResponse($result, 'Challenge scoring unit started successfully', 201);
    }

    public function scoreUnit(UpdateChallengeUnitScoreRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($this->service->setScore($request->user(), $challenge, $unit, $request->validated()), 'Challenge unit score updated successfully');
    }

    public function shot(RecordChallengeShotRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($this->service->recordShot($request->user(), $challenge, $unit, $request->validated()), 'Challenge shot recorded successfully', 201);
    }

    public function undo(ChallengeActionRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($this->service->undoShot($request->user(), $challenge, $unit, $request->validated()), 'Latest Challenge shot undone successfully');
    }

    public function complete(CompleteChallengeUnitRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($this->service->completeUnit($request->user(), $challenge, $unit, $request->validated()), 'Challenge unit completed successfully');
    }

    public function adjust(AdjustChallengeScoreRequest $request, Challenge $challenge)
    {
        return $this->mutationResponse($this->service->adjustScore($request->user(), $challenge, $request->validated()), 'Challenge score adjustment applied successfully');
    }

    public function cancel(ChallengeActionRequest $request, Challenge $challenge)
    {
        return $this->mutationResponse($this->service->cancel($request->user(), $challenge, $request->validated()), 'Challenge cancelled successfully');
    }

    public function destroy(Request $request, Challenge $challenge)
    {
        $this->service->delete($request->user(), $challenge);

        return Response::successResponse(null, 'Challenge deleted successfully');
    }

    private function mutationResponse(array $result, string $message, int $status = 200)
    {
        return Response::successResponse([
            ...$result['state'], 'idempotent_replay' => $result['idempotent_replay'], 'operation' => $result['result'],
        ], $result['idempotent_replay'] ? 'This Challenge operation was already committed' : $message, $result['idempotent_replay'] ? 200 : $status);
    }
}
