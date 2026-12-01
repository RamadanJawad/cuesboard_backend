<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\SetCompetitionMatchWinnerRequest;
use App\Http\Resources\Matches\CompetitionMatchResource;
use App\Models\Matches\CompetitionMatch;
use App\Services\Matches\CompetitionMatchWinnerService;
use Illuminate\Support\Facades\Response;

class CompetitionMatchWinnerController extends Controller
{
    public function __construct(private readonly CompetitionMatchWinnerService $service)
    {
    }

    public function update(SetCompetitionMatchWinnerRequest $request, CompetitionMatch $match)
    {
        $result = $this->service->setWinner(
            $request->user(),
            $match,
            (int) $request->validated('winner_id'),
        );

        return Response::successResponse([
            'match' => (new CompetitionMatchResource($result['match']))->resolve($request),
            'next_match' => $result['next_match']
                ? (new CompetitionMatchResource($result['next_match']))->resolve($request)
                : null,
            'next_match_created' => $result['next_match_created'],
            'loser_next_match' => $result['loser_next_match']
                ? (new CompetitionMatchResource($result['loser_next_match']))->resolve($request)
                : null,
            'loser_next_match_created' => $result['loser_next_match_created'],
            'advancement' => $result['next_match']
                ? 'advanced_to_next_bracket_round'
                : ($result['loser_next_match']
                    ? 'advanced_to_losers_bracket'
                : ($result['match']->round_type === 'final'
                    ? 'competition_final'
                    : 'regular_round_requires_manual_scheduling')),
        ], 'Match winner recorded successfully');
    }
}
