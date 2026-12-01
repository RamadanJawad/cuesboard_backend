<?php

namespace App\Http\Controllers\Api\Article;

use App\Http\Controllers\Controller;
use App\Http\Requests\Article\OrganizerArticleListRequest;
use App\Http\Requests\Article\StoreArticleRequest;
use App\Http\Requests\Article\SubmitArticleRequest;
use App\Http\Requests\Article\UpdateArticleRequest;
use App\Http\Resources\Article\ArticleDetailResource;
use App\Http\Resources\Article\ArticleManagementListResource;
use App\Http\Resources\PaginationResource;
use App\Services\Article\ArticleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class OrganizerArticleController extends Controller
{
    public function __construct(private readonly ArticleService $articles) {}

    public function index(OrganizerArticleListRequest $request)
    {
        $paginator = $this->articles->organizerList($request->user(), $request->validated());

        return Response::successResponse(
            (new PaginationResource($paginator, ArticleManagementListResource::class))->resolve($request),
            'Organizer articles retrieved successfully',
        );
    }

    public function store(StoreArticleRequest $request)
    {
        $article = $this->articles->createDraft($request->user(), $request->validated());

        return Response::successResponse(
            (new ArticleDetailResource($article))->resolve($request),
            'Article draft created successfully',
            201,
        );
    }

    public function show(Request $request, int $article)
    {
        return Response::successResponse(
            (new ArticleDetailResource($this->articles->organizerDetails($request->user(), $article)))->resolve($request),
            'Article retrieved successfully',
        );
    }

    public function update(UpdateArticleRequest $request, int $article)
    {
        $updated = $this->articles->updateOwned($request->user(), $article, $request->validated());

        return Response::successResponse(
            (new ArticleDetailResource($updated))->resolve($request),
            'Article updated successfully',
        );
    }

    public function submit(SubmitArticleRequest $request, int $article)
    {
        $submitted = $this->articles->submit($request->user(), $article);

        return Response::successResponse(
            (new ArticleDetailResource($submitted))->resolve($request),
            'Article submitted for review successfully',
        );
    }

    public function destroy(Request $request, int $article)
    {
        abort_unless($request->user()?->is_organizer, 403);
        $this->articles->deleteOwned($request->user(), $article);

        return Response::successResponse(null, 'Article deleted successfully');
    }
}
