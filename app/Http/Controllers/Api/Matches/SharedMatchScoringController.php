<?php

namespace App\Http\Controllers\Api\Matches;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\CompleteSharedMatchUnitRequest;
use App\Http\Requests\Matches\SubmitSharedMatchScoreRequest;
use App\Models\Matches\MatchScoringAccess;
use App\Services\Matches\MatchScoringAccessService;
use App\Services\Matches\MatchScoringService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class SharedMatchScoringController extends Controller
{
    public function __construct(
        private readonly MatchScoringAccessService $accessService,
        private readonly MatchScoringService $scoringService,
    ) {}

    public function show(Request $request)
    {
        $access = $request->attributes->get('match_scoring_access');
        abort_unless($access instanceof MatchScoringAccess, 401, 'A valid match scoring capability is required.');

        $data = $this->accessService->sharedState(
            $access,
            (string) $request->attributes->get('match_scoring_token_hash'),
        );

        return Response::successResponse($data, 'Shared match scoring details retrieved successfully');
    }

    public function submit(SubmitSharedMatchScoreRequest $request)
    {
        $access = $request->attributes->get('match_scoring_access');
        abort_unless($access instanceof MatchScoringAccess, 401, 'A valid match scoring capability is required.');

        $result = $this->scoringService->submitSharedAdjustments(
            $access,
            (string) $request->attributes->get('match_scoring_token_hash'),
            $request->validated(),
        );

        return Response::successResponse($result, $result['idempotent_replay']
            ? 'This score submission was already committed; current match score returned'
            : 'Score adjustments submitted successfully');
    }

    public function complete(CompleteSharedMatchUnitRequest $request)
    {
        $access = $request->attributes->get('match_scoring_access');
        abort_unless($access instanceof MatchScoringAccess, 401, 'A valid match scoring capability is required.');

        $result = $this->scoringService->completeSharedUnit(
            $access,
            (string) $request->attributes->get('match_scoring_token_hash'),
            $request->validated(),
        );

        return Response::successResponse($result, $result['idempotent_replay']
            ? 'This rack completion was already committed; current match score returned'
            : 'Rack completed successfully');
    }
}
