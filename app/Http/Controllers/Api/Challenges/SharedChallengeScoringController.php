<?php

namespace App\Http\Controllers\Api\Challenges;

use App\Http\Controllers\Controller;
use App\Http\Requests\Challenges\AdjustChallengeScoreRequest;
use App\Http\Requests\Challenges\CompleteChallengeUnitRequest;
use App\Http\Requests\Challenges\RecordChallengeShotRequest;
use App\Http\Requests\Challenges\StartChallengeUnitRequest;
use App\Http\Requests\Challenges\UpdateChallengeUnitScoreRequest;
use App\Models\Challenge;
use App\Models\ChallengeMatch;
use App\Models\ChallengeScoringAccess;
use App\Services\Challenges\ChallengeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class SharedChallengeScoringController extends Controller
{
    public function __construct(private readonly ChallengeService $service) {}

    public function show(Request $request, Challenge $challenge)
    {
        [$access, $tokenHash] = $this->capability($request);
        return Response::successResponse(
            $this->service->sharedScoringState($challenge, $access, $tokenHash),
            'Shared Challenge scoring state retrieved successfully',
        );
    }

    public function startUnit(StartChallengeUnitRequest $request, Challenge $challenge)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->startUnit($access, $challenge, $request->validated(), $tokenHash), 'Challenge scoring unit started successfully', 201);
    }

    public function scoreUnit(UpdateChallengeUnitScoreRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->setScore($access, $challenge, $unit, $request->validated(), $tokenHash), 'Challenge unit score updated successfully');
    }

    public function shot(RecordChallengeShotRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->recordShot($access, $challenge, $unit, $request->validated(), $tokenHash), 'Challenge shot recorded successfully', 201);
    }

    public function undo(\App\Http\Requests\Challenges\ChallengeActionRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->undoShot($access, $challenge, $unit, $request->validated(), $tokenHash), 'Latest Challenge shot undone successfully');
    }

    public function complete(CompleteChallengeUnitRequest $request, Challenge $challenge, ChallengeMatch $unit)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->completeUnit($access, $challenge, $unit, $request->validated(), $tokenHash), 'Challenge unit completed successfully');
    }

    public function adjust(AdjustChallengeScoreRequest $request, Challenge $challenge)
    {
        return $this->mutationResponse($request, $challenge, fn ($access, $tokenHash) => $this->service->adjustScore($access, $challenge, $request->validated(), $tokenHash), 'Challenge score adjustment applied successfully');
    }

    private function mutationResponse(Request $request, Challenge $challenge, callable $mutate, string $message, int $status = 200)
    {
        [$access, $tokenHash] = $this->capability($request);
        $result = $mutate($access, $tokenHash);
        return Response::successResponse([
            ...$result['state'], 'idempotent_replay' => $result['idempotent_replay'], 'operation' => $result['result'],
        ], $result['idempotent_replay'] ? 'This Challenge operation was already committed' : $message, $result['idempotent_replay'] ? 200 : $status);
    }

    /** @return array{0:ChallengeScoringAccess,1:string} */
    private function capability(Request $request): array
    {
        $access = $request->attributes->get('challenge_scoring_access');
        abort_unless($access instanceof ChallengeScoringAccess, 401, 'A valid Challenge scoring capability is required.');
        return [$access, (string) $request->attributes->get('challenge_scoring_token_hash')];
    }
}
