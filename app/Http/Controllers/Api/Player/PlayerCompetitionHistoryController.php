<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\Player\PlayerCompetitionHistoryRequest;
use App\Http\Requests\Player\PlayerMatchHistoryRequest;
use App\Http\Resources\PaginationResource;
use App\Http\Resources\Player\PlayerCompetitionHistoryResource;
use App\Http\Resources\Player\PlayerMatchHistoryResource;
use App\Models\Player\Player;
use App\Services\Player\PlayerCompetitionHistoryService;
use App\Services\Player\PlayerCompetitionSummaryService;
use App\Services\Player\PlayerMatchHistoryService;
use App\Services\Player\PlayerService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class PlayerCompetitionHistoryController extends Controller
{
    public function __construct(
        private readonly PlayerCompetitionHistoryService $history,
        private readonly PlayerMatchHistoryService $matches,
        private readonly PlayerCompetitionSummaryService $summary,
        private readonly PlayerService $players,
    ) {}

    public function myCompetitions(PlayerCompetitionHistoryRequest $request)
    {
        return $this->competitionList($request, $this->authenticatedPlayer($request), $request->validated('type'), false);
    }

    public function publicCompetitions(PlayerCompetitionHistoryRequest $request, int $player)
    {
        return $this->competitionList($request, $this->publicPlayer($player), $request->validated('type'), true);
    }

    public function myMatches(PlayerMatchHistoryRequest $request)
    {
        $paginator = $this->matches->list($this->authenticatedPlayer($request), $request->validated());

        return Response::successResponse(
            (new PaginationResource($paginator, PlayerMatchHistoryResource::class))->resolve($request),
            'Your matches retrieved successfully',
        );
    }

    public function publicMatches(PlayerMatchHistoryRequest $request, int $player)
    {
        $paginator = $this->matches->list($this->publicPlayer($player), $request->validated(), true);

        return Response::successResponse(
            (new PaginationResource($paginator, PlayerMatchHistoryResource::class))->resolve($request),
            'Player matches retrieved successfully',
        );
    }

    public function mySummary(Request $request)
    {
        return Response::successResponse(
            $this->summary->summarize($this->authenticatedPlayer($request)),
            'Your competition summary retrieved successfully',
        );
    }

    public function publicSummary(Request $request, int $player)
    {
        return Response::successResponse(
            $this->summary->summarize($this->publicPlayer($player), true),
            'Player competition summary retrieved successfully',
        );
    }

    private function competitionList(
        PlayerCompetitionHistoryRequest $request,
        Player $player,
        ?string $type,
        bool $public,
    ) {
        $paginator = $this->history->list($player, $type, $request->validated(), $public);

        return Response::successResponse(
            (new PaginationResource($paginator, PlayerCompetitionHistoryResource::class))->resolve($request),
            $public ? 'Player competitions retrieved successfully' : 'Your competitions retrieved successfully',
        );
    }

    private function authenticatedPlayer(Request $request): Player
    {
        $user = $request->user();
        if (!$user || $user->type !== 'user') {
            throw new AuthorizationException('An authenticated Player is required.');
        }

        return $user->player()->firstOrFail();
    }

    private function publicPlayer(int $id): Player
    {
        return $this->players->findPublicPlayer($id);
    }
}
