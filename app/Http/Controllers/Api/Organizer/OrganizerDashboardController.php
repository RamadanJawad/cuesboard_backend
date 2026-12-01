<?php

namespace App\Http\Controllers\Api\Organizer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizer\OrganizerDashboardRequest;
use App\Http\Resources\Organizer\OrganizerDashboardResource;
use App\Services\Organizer\OrganizerDashboardService;
use Illuminate\Support\Facades\Response;

class OrganizerDashboardController extends Controller
{
    public function __construct(private readonly OrganizerDashboardService $dashboardService) {}

    public function show(OrganizerDashboardRequest $request)
    {
        $dashboard = $this->dashboardService->getDashboard($request->user());

        return Response::successResponse(
            (new OrganizerDashboardResource($dashboard))->resolve($request),
            'Organizer dashboard retrieved successfully',
        );
    }
}
