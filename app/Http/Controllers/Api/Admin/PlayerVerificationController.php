<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Player\AdminPlayerVerificationRequest;
use App\Http\Resources\Player\PlayerVerificationResource;
use App\Services\Player\PlayerVerificationService;
use Illuminate\Support\Facades\Response;

class PlayerVerificationController extends Controller
{
    public function __construct(private readonly PlayerVerificationService $players) {}

    public function verify(AdminPlayerVerificationRequest $request, int $player)
    {
        return Response::successResponse(
            (new PlayerVerificationResource($this->players->verify($player, $request->user())))->resolve($request),
            'Player verified successfully',
        );
    }

    public function unverify(AdminPlayerVerificationRequest $request, int $player)
    {
        return Response::successResponse(
            (new PlayerVerificationResource($this->players->unverify($player, $request->user())))->resolve($request),
            'Player verification removed successfully',
        );
    }
}
