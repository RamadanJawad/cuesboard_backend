<?php

namespace App\Http\Controllers\Api\Article;

use App\Http\Controllers\Controller;
use App\Http\Requests\Article\AdminArticleListRequest;
use App\Http\Requests\Article\RejectArticleRequest;
use App\Http\Requests\Article\SetArticleFeaturedRequest;
use App\Http\Resources\Article\ArticleDetailResource;
use App\Http\Resources\Article\ArticleManagementListResource;
use App\Http\Resources\PaginationResource;
use App\Services\Article\ArticleService;
use Illuminate\Support\Facades\Response;

class AdminArticleController extends Controller
{
    public function __construct(private readonly ArticleService $articles) {}

    public function index(AdminArticleListRequest $request)
    {
        $paginator = $this->articles->adminList($request->validated());

        return Response::successResponse(
            (new PaginationResource($paginator, ArticleManagementListResource::class))->resolve($request),
            'Articles retrieved successfully',
        );
    }

    public function show(AdminArticleListRequest $request, int $article)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->adminDetails($article)))->resolve($request),
            'Article retrieved successfully',
        );
    }

    public function approve(AdminArticleListRequest $request, int $article)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->approve($request->user(), $article)))->resolve($request),
            'Article approved and published successfully',
        );
    }

    public function reject(RejectArticleRequest $request, int $article)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->reject($request->user(), $article, $request->validated('reason'))))->resolve($request),
            'Article rejected successfully',
        );
    }

    public function featured(SetArticleFeaturedRequest $request, int $article)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->setFeatured($article, (bool) $request->validated('is_featured'))))->resolve($request),
            'Article featured status updated successfully',
        );
    }
}
