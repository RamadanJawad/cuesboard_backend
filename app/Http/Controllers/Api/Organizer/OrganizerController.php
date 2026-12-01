<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\UpsertOrganizerProfileRequest;
use App\Http\Resources\Organizer\OrganizerResource;
use App\Services\Organizer\OrganizerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class OrganizerController extends Controller
{
    public function __construct(
        private readonly OrganizerService $organizerService,
    ) {}

    public function show(Request $request)
    {
        $organizer = $this->organizerService->getAuthenticatedUserOrganizer(
            $request->user(),
        );

        if (!$organizer) {
            return Response::errorResponse(
                'Organizer profile not found',
                null,
                ResponseStatus::HTTP_NOT_FOUND,
            );
        }

        return Response::successResponse(
            (new OrganizerResource($organizer))->resolve(),
            'Organizer profile retrieved successfully',
        );
    }

    public function upsertProfile(UpsertOrganizerProfileRequest $request)
    {
        $result = $this->organizerService->upsertProfile(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            (new OrganizerResource($result['organizer']))->resolve(),
            'Organizer profile saved successfully',
            $result['created'] ? ResponseStatus::HTTP_CREATED : ResponseStatus::HTTP_OK,
        );
    }
}
