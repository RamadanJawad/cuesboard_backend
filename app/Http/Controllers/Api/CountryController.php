<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CountryResource;
use App\Services\CountryService;
use Illuminate\Support\Facades\Response;

class CountryController extends Controller
{
    public function __construct(
        private readonly CountryService $countryService,
    ) {}

    public function index()
    {
        $countries = $this->countryService->getActiveCountries();

        return Response::successResponse(
            CountryResource::collection($countries)->resolve(),
            'Countries retrieved successfully',
        );
    }
}
