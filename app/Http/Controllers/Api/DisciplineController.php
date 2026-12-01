<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Player\DisciplineResource;
use Illuminate\Support\Facades\Response;

class DisciplineController extends Controller
{
    public function index()
    {
        $disciplines = collect(config('disciplines'))
            ->sortBy('id')
            ->values();

        return Response::successResponse(
            DisciplineResource::collection($disciplines)->resolve(),
            'Disciplines retrieved successfully',
        );
    }
}
