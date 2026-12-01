<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Home\HomeResource;
use App\Services\Home\HomeService;
use Illuminate\Support\Facades\Response;

class HomeController extends Controller
{
    public function __construct(private readonly HomeService $home) {}

    public function index()
    {
        return Response::successResponse(
            (new HomeResource($this->home->getHome()))->resolve(request()),
            'Home data retrieved successfully',
        );
    }
}
