<?php

namespace App\Http\Controllers\Api\Article;

use App\Http\Controllers\Controller;
use App\Http\Requests\Article\PublicArticleListRequest;
use App\Http\Resources\Article\ArticleDetailResource;
use App\Http\Resources\Article\ArticleListResource;
use App\Http\Resources\PaginationResource;
use App\Services\Article\ArticleService;
use Illuminate\Support\Facades\Response;

class ArticleController extends Controller
{
    public function __construct(private readonly ArticleService $articles) {}

    public function index(PublicArticleListRequest $request)
    {
        $paginator = $this->articles->publicList($request->validated());

        return Response::successResponse(
            (new PaginationResource($paginator, ArticleListResource::class))->resolve($request),
            'Articles retrieved successfully',
        );
    }

    public function show(string $slug)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->publicDetails($slug)))->resolve(),
            'Article retrieved successfully',
        );
    }
}
