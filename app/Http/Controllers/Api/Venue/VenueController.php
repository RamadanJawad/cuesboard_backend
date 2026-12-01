<?php

namespace App\Http\Controllers\Api\Venue;

use App\Http\Controllers\Controller;
use App\Http\Requests\Venue\ListVenuesRequest;
use App\Http\Requests\Venue\StoreVenueRequest;
use App\Http\Requests\Venue\UpdateVenueRequest;
use App\Http\Resources\Venue\VenueResource;
use App\Services\Venue\VenueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class VenueController extends Controller
{
    public function __construct(
        private readonly VenueService $venueService,
    ) {}

    public function index(ListVenuesRequest $request)
    {
        $venues = $this->venueService->listForAuthenticatedOrganizer(
            $request->user(),
            $request->validated(),
        );

        return Response::successResponse(
            VenueResource::collection($venues)->resolve(),
            'Venues retrieved successfully',
        );
    }

    public function show(Request $request, int $venue)
    {
        $venue = $this->venueService->findForAuthenticatedOrganizer($request->user(), $venue);

        return Response::successResponse(
            (new VenueResource($venue))->resolve(),
            'Venue retrieved successfully',
        );
    }

    public function store(StoreVenueRequest $request)
    {
        $venue = $this->venueService->create($request->user(), $request->validated());

        return Response::successResponse(
            (new VenueResource($venue))->resolve(),
            'Venue created successfully',
            ResponseStatus::HTTP_CREATED,
        );
    }

    public function update(UpdateVenueRequest $request, int $venue)
    {
        $venue = $this->venueService->update(
            $request->user(),
            $venue,
            $request->validated(),
        );

        return Response::successResponse(
            (new VenueResource($venue))->resolve(),
            'Venue updated successfully',
        );
    }

    public function destroy(Request $request, int $venue)
    {
        $this->venueService->delete($request->user(), $venue);

        return Response::successResponse(null, 'Venue deleted successfully');
    }
}
