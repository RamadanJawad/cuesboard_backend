<?php

namespace App\Http\Controllers\Api\Article;

use App\Http\Controllers\Controller;
use App\Http\Requests\Article\AdminArticleCategoryListRequest;
use App\Http\Requests\Article\StoreArticleCategoryRequest;
use App\Http\Requests\Article\UpdateArticleCategoryRequest;
use App\Http\Resources\Article\ArticleCategoryResource;
use App\Http\Resources\PaginationResource;
use App\Models\Article\ArticleCategory;
use App\Services\Article\ArticleCategoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class ArticleCategoryController extends Controller
{
    public function __construct(private readonly ArticleCategoryService $categories) {}

    public function index()
    {
        return Response::successResponse(
            ArticleCategoryResource::collection($this->categories->activeCategories())->resolve(),
            'Article categories retrieved successfully',
        );
    }

    public function adminIndex(AdminArticleCategoryListRequest $request)
    {
        $paginator = $this->categories->adminList($request->validated('per_page') ?? 20);

        return Response::successResponse(
            (new PaginationResource($paginator, ArticleCategoryResource::class))->resolve($request),
            'Article categories retrieved successfully',
        );
    }

    public function store(StoreArticleCategoryRequest $request)
    {
        $category = $this->categories->create($request->validated());

        return Response::successResponse(
            (new ArticleCategoryResource($category))->resolve(),
            'Article category created successfully',
            201,
        );
    }

    public function update(UpdateArticleCategoryRequest $request, ArticleCategory $category)
    {
        $category = $this->categories->update($category, $request->validated());

        return Response::successResponse(
            (new ArticleCategoryResource($category))->resolve(),
            'Article category updated successfully',
        );
    }

    public function destroy(Request $request, ArticleCategory $category)
    {
        abort_unless(in_array($request->user()?->type, ['admin', 'management'], true) && $request->user()?->status === 'ACTIVE', 403);
        $this->categories->delete($category);

        return Response::successResponse(null, 'Article category deleted successfully');
    }
}
