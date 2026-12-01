<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Matches\CompleteMatchUnitRequest;
use App\Http\Requests\Matches\RecordMatchShotRequest;
use App\Http\Requests\Matches\StartCompetitionMatchRequest;
use App\Http\Requests\Matches\SubmitSharedMatchScoreRequest;
use App\Http\Requests\Matches\UpdateMatchScoreRequest;
use App\Http\Requests\Matches\UpdateMatchUnitScoreRequest;
use App\Http\Resources\Matches\MatchScoringResource;
use App\Models\Matches\CompetitionMatch;
use App\Models\Matches\MatchDetail;
use App\Services\Matches\MatchScoringService;
use Illuminate\Support\Facades\Response;

class MatchScoringController extends Controller
{
    public function __construct(private readonly MatchScoringService $service) {}

    public function show(CompetitionMatch $match)
    {
        $state = $this->service->state(request()->user(), $match);
        return Response::successResponse((new MatchScoringResource($state))->resolve(request()), 'Live match scoring state retrieved successfully');
    }

    public function start(StartCompetitionMatchRequest $request, CompetitionMatch $match)
    {
        $state = $this->service->start($request->user(), $match, (int) $request->validated('breaker_player_id'));
        return Response::successResponse((new MatchScoringResource($state))->resolve($request), 'Match started successfully', 200);
    }

    public function submitDraft(SubmitSharedMatchScoreRequest $request, CompetitionMatch $match)
    {
        $result = $this->service->submitOrganizerAdjustments($request->user(), $match, $request->validated());

        return Response::successResponse($result, $result['idempotent_replay']
            ? 'This score submission was already committed; current match score returned'
            : 'Score adjustments submitted successfully');
    }

    public function updateMatchScore(UpdateMatchScoreRequest $request, CompetitionMatch $match)
    {
        $result = $this->service->updateMatchScore($request->user(), $match, $request->validated());
        $updatedMatch = $result['match'];
        $advancement = $result['advancement'] ?? [];
        $nextMatch = $advancement['next_match'] ?? null;
        $loserNextMatch = $advancement['loser_next_match'] ?? null;

        return Response::successResponse([
            'match_id' => (int) $updatedMatch->id,
            'status' => $updatedMatch->status,
            'score' => [
                'player_1' => (int) $updatedMatch->player_1_score,
                'player_2' => (int) $updatedMatch->player_2_score,
            ],
            'score_revision' => (int) $updatedMatch->score_revision,
            'winner_id' => $updatedMatch->winner_id ? (int) $updatedMatch->winner_id : null,
            'idempotent_replay' => (bool) $result['idempotent_replay'],
            'next_match' => $nextMatch ? [
                'id' => (int) $nextMatch->id,
                'match_number' => (int) $nextMatch->match_number,
            ] : null,
            'next_match_created' => (bool) ($advancement['next_match_created'] ?? false),
            'loser_next_match' => $loserNextMatch ? [
                'id' => (int) $loserNextMatch->id,
                'match_number' => (int) $loserNextMatch->match_number,
            ] : null,
            'loser_next_match_created' => (bool) ($advancement['loser_next_match_created'] ?? false),
        ], $result['idempotent_replay'] ? 'This match score was already committed; current score returned' : 'Match score updated successfully');
    }

    public function startNext(CompetitionMatch $match)
    {
        $state = $this->service->startNextUnit(request()->user(), $match);
        return Response::successResponse((new MatchScoringResource($state))->resolve(request()), 'Next unit started successfully', 201);
    }

    public function score(UpdateMatchUnitScoreRequest $request, CompetitionMatch $match, MatchDetail $unit)
    {
        $state = $this->service->setFrameScore($request->user(), $match, $unit, (int) $request->validated('player_1_points'), (int) $request->validated('player_2_points'));
        return Response::successResponse((new MatchScoringResource($state))->resolve($request), 'Frame score updated successfully');
    }

    public function shot(RecordMatchShotRequest $request, CompetitionMatch $match, MatchDetail $unit)
    {
        $result = $this->service->recordShot($request->user(), $match, $unit, $request->validated());
        return Response::successResponse([
            'shot' => ['id' => $result['shot']->id, 'player_id' => $result['shot']->player_id,
                'shot_number' => $result['shot']->shot_number, 'visit_number' => $result['shot']->visit_number,
                'shot_type' => $result['shot']->shot_type, 'shot_result' => $result['shot']->shot_result,
                'ball_types' => $result['shot']->ball_types, 'balls_potted' => $result['shot']->balls_potted,
                'points_awarded' => $result['shot']->points_awarded, 'is_foul' => $result['shot']->is_foul],
            'scoring' => (new MatchScoringResource($result['state']))->resolve($request),
        ], $result['idempotent_replay'] ? 'Shot submission already recorded; existing shot returned' : 'Shot recorded successfully', $result['idempotent_replay'] ? 200 : 201);
    }

    public function undo(CompetitionMatch $match, MatchDetail $unit)
    {
        $state = $this->service->undoShot(request()->user(), $match, $unit);
        return Response::successResponse((new MatchScoringResource($state))->resolve(request()), 'Latest shot undone successfully');
    }

    public function complete(CompleteMatchUnitRequest $request, CompetitionMatch $match, MatchDetail $unit)
    {
        $result = $this->service->completeUnit(
            $request->user(),
            $match,
            $unit,
            (int) $request->validated('winner_id'),
            $request->validated('win_reason'),
            $request->validated('finish_type'),
        );
        $state = (new MatchScoringResource($result['state']))->resolve($request);
        $completed = $result['completed_unit'];
        $state['completed_unit'] = [
            'id' => $completed->id, 'unit_number' => $completed->unit_number, 'unit_type' => $completed->unit_type,
            'winner_id' => $completed->winner_id, 'status' => $completed->status,
            'finish_type' => $completed->finish_type,
            'number_of_units_player_1' => $completed->number_of_units_player_1,
            'number_of_units_player_2' => $completed->number_of_units_player_2,
            'started_at' => $completed->started_at, 'finished_at' => $completed->finished_at,
        ];
        $state['next_match'] = $result['next_match'] ? [
            'id' => $result['next_match']->id, 'match_number' => $result['next_match']->match_number,
            'status' => $result['next_match']->status,
        ] : null;
        $state['next_match_created'] = $result['next_match_created'];
        $state['loser_next_match'] = $result['loser_next_match'] ? [
            'id' => $result['loser_next_match']->id,
            'match_number' => $result['loser_next_match']->match_number,
            'bracket_side' => $result['loser_next_match']->bracket_side,
            'player_1_id' => $result['loser_next_match']->player_1_id,
            'player_2_id' => $result['loser_next_match']->player_2_id,
            'status' => $result['loser_next_match']->status,
        ] : null;
        $state['loser_next_match_created'] = $result['loser_next_match_created'];
        $state['advancement'] = $result['advancement'];
        return Response::successResponse($state, 'Unit completed successfully');
    }
}
