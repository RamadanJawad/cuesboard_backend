<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrganizerPackage\PublicOrganizerPackageListRequest;
use App\Http\Resources\OrganizerPackageResource;
use App\Models\SubscriptionPackage;
use Illuminate\Support\Facades\Response;

class OrganizerPackageController extends Controller
{
    public function index(PublicOrganizerPackageListRequest $request)
    {
        $filters = $request->validated();

        $packages = SubscriptionPackage::query()
            ->active()
            ->when(
                isset($filters['group']) && $filters['group'] !== '',
                fn ($query) => $query->where('group_key', $filters['group']),
            )
            ->orderBy('group_key')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SubscriptionPackage $package) => (new OrganizerPackageResource($package))->resolve($request))
            ->values()
            ->all();

        return Response::successResponse($packages, 'Organizer packages retrieved successfully');
    }
}
