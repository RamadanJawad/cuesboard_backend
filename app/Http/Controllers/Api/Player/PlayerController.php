<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Requests\Player\ListPlayersRequest;
use App\Http\Requests\Player\UpsertPlayerProfileRequest;
use App\Http\Resources\PaginationResource;
use App\Http\Resources\Player\PlayerListResource;
use App\Http\Resources\Player\PlayerResource;
use App\Http\Resources\Player\PublicPlayerResource;
use App\Services\Player\PlayerParticipationService;
use App\Services\Player\PlayerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class PlayerController extends Controller
{
    public function __construct(
        private readonly PlayerService $playerService,
        private readonly PlayerParticipationService $participations,
    ) {}

    public function index(ListPlayersRequest $request)
    {
        $players = $this->playerService->listPublicPlayers($request->validated());
        $pagination = (new PaginationResource($players, PlayerListResource::class))->resolve($request);

        return Response::successResponse($pagination, 'Players retrieved successfully');
    }

    public function show(Request $request, int $player)
    {
        $player = $this->playerService->findPublicPlayer($player);
        $player->setAttribute('public_participation_counts', $this->participations->publicParticipationCounts($player));

        return Response::successResponse(
            (new PublicPlayerResource($player))->resolve($request),
            'Player retrieved successfully',
        );
    }

    public function upsertProfile(UpsertPlayerProfileRequest $request)
    {
        $result = $this->playerService->upsertProfile(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new PlayerResource($result['player']))->resolve(),
            'Player profile saved successfully',
            $result['created'] ? ResponseStatus::HTTP_CREATED : ResponseStatus::HTTP_OK,
        );
    }
}
