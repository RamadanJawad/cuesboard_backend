<?php

namespace App\Services\Article;

use App\Models\Article\Article;
use App\Models\Article\ArticleCategory;
use App\Models\Competition\Competition;
use App\Models\Organizer\Organizer;
use App\Models\Player\Player;
use App\Models\User;
use App\Services\Notifications\DatabaseNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

class ArticleService
{
    public function __construct(
        private readonly ArticleHtmlSanitizer $sanitizer,
        private readonly DatabaseNotificationService $notifications,
    ) {}

    public function latestPublic(int $limit = 3)
    {
        return Article::query()
            ->select(['id', 'organizer_id', 'article_category_id', 'title', 'slug', 'cover', 'published_at'])
            ->selectRaw('SUBSTRING(description, 1, 4096) AS description')
            ->with(['category:id,name,slug', 'organizer:id,name,logo'])
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function publicList(array $filters): LengthAwarePaginator
    {
        $query = Article::query()
            ->select(['id', 'organizer_id', 'article_category_id', 'title', 'slug', 'cover', 'is_featured', 'published_at'])
            ->selectRaw('SUBSTRING(description, 1, 4096) AS description')
            ->with(['category:id,name,slug', 'organizer:id,name,logo'])
            ->where('status', 'published')
            ->whereNotNull('published_at');

        if (isset($filters['article_category_id'])) {
            $query->where('article_category_id', $filters['article_category_id']);
        }
        if (isset($filters['category'])) {
            $query->whereHas('category', fn (Builder $category) => $category->where('slug', $filters['category'])->where('is_active', true));
        }
        if (isset($filters['is_featured'])) {
            $query->where('is_featured', (bool) $filters['is_featured']);
        }
        if (isset($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }

        return $query->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function publicDetails(string $slug): Article
    {
        return Article::query()
            ->with(['category:id,name,slug', 'organizer:id,name,logo'])
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('slug', $slug)
            ->firstOrFail();
    }

    public function organizerList(User $user, array $filters): LengthAwarePaginator
    {
        $organizer = $this->organizerFor($user);
        $query = $organizer->articles()->getQuery()->with(['category:id,name,slug', 'organizer:id,name,logo']);
        $this->selectManagementListColumns($query);
        $this->applyManagementFilters($query, $filters);

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
    }

    public function adminList(array $filters): LengthAwarePaginator
    {
        $query = Article::query()->with(['category:id,name,slug', 'organizer:id,name,logo']);
        $this->selectManagementListColumns($query);
        $this->applyManagementFilters($query, $filters);
        foreach (['organizer_id', 'is_featured'] as $field) {
            if (array_key_exists($field, $filters)) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['submitted_from'])) {
            $query->whereDate('submitted_at', '>=', $filters['submitted_from']);
        }
        if (isset($filters['submitted_to'])) {
            $query->whereDate('submitted_at', '<=', $filters['submitted_to']);
        }

        return $query->orderByRaw("CASE WHEN status = 'pending_review' THEN 0 ELSE 1 END")
            ->orderByDesc('submitted_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
    }

    public function createDraft(User $user, array $data): Article
    {
        $organizer = $this->organizerFor($user);
        $newPath = null;

        try {
            for ($attempt = 0; ; $attempt++) {
                try {
                    $article = DB::transaction(function () use ($organizer, $data, &$newPath): Article {
                        $article = new Article;
                        $article->organizer_id = $organizer->getKey();
                        $this->fillArticle($article, $data, $newPath);
                        $article->status = 'draft';
                        $article->is_featured = false;
                        $article->save();

                        return $article->load($this->detailRelations());
                    }, 3);
                    break;
                } catch (QueryException $exception) {
                    if ($attempt >= 3 || ! $this->isUniqueConflict($exception)) {
                        throw $exception;
                    }
                }
            }
        } catch (Throwable $exception) {
            $this->deleteStoredFiles([$newPath]);
            throw $exception;
        }

        return $article;
    }

    public function organizerDetails(User $user, int $articleId): Article
    {
        return $this->organizerFor($user)->articles()->with($this->detailRelations())->findOrFail($articleId);
    }

    public function adminDetails(int $articleId): Article
    {
        return Article::query()->with($this->detailRelations())->findOrFail($articleId);
    }

    public function updateOwned(User $user, int $articleId, array $data): Article
    {
        $organizer = $this->organizerFor($user);
        $newPath = null;
        $oldPath = null;

        try {
            for ($attempt = 0; ; $attempt++) {
                try {
                    $oldPath = null;
                    $article = DB::transaction(function () use ($organizer, $articleId, $data, &$newPath, &$oldPath): Article {
                        $article = $organizer->articles()->lockForUpdate()->findOrFail($articleId);
                        if ($article->status === 'pending_review') {
                            throw new ConflictHttpException('An article cannot be edited while it is pending review.');
                        }

                        $wasPublished = $article->status === 'published';
                        $oldPath = $article->getRawOriginal('cover');
                        $this->fillArticle($article, $data, $newPath);
                        $contentChanged = $article->isDirty([
                            'article_category_id', 'title', 'slug', 'description', 'cover',
                            'redirect_type', 'redirect_player_id', 'redirect_competition_id',
                        ]);

                        if ($wasPublished && $contentChanged) {
                            $article->status = 'pending_review';
                            $article->submitted_at = now();
                            $article->reviewed_at = null;
                            $article->reviewed_by = null;
                            $article->rejection_reason = null;
                            $article->published_at = null;
                            $article->is_featured = false;
                        }

                        $article->save();

                        if ($wasPublished && $contentChanged) {
                            $this->notifyArticleModerators($article, $organizer->user_id, 'article:'.$article->getKey().':submitted:'.$article->submitted_at?->format('U.u'));
                        }

                        return $article->load($this->detailRelations());
                    }, 3);
                    break;
                } catch (QueryException $exception) {
                    if ($attempt >= 3 || ! $this->isUniqueConflict($exception)) {
                        throw $exception;
                    }
                }
            }
        } catch (Throwable $exception) {
            $this->deleteStoredFiles([$newPath]);
            throw $exception;
        }

        if ($oldPath && $newPath && $oldPath !== $newPath) {
            $this->deleteStoredFiles([$oldPath]);
        }

        return $article;
    }

    public function submit(User $user, int $articleId): Article
    {
        $organizer = $this->organizerFor($user);

        return DB::transaction(function () use ($organizer, $articleId): Article {
            $article = $organizer->articles()->with('category')->lockForUpdate()->findOrFail($articleId);
            if (! in_array($article->status, ['draft', 'rejected'], true)) {
                throw new ConflictHttpException('Only draft or rejected articles can be submitted for review.');
            }

            $this->validateForPublication($article);
            $article->status = 'pending_review';
            $article->submitted_at = now();
            $article->reviewed_at = null;
            $article->reviewed_by = null;
            $article->rejection_reason = null;
            $article->published_at = null;
            $article->is_featured = false;
            $article->save();

            $this->notifyArticleModerators(
                $article,
                $organizer->user_id,
                'article:'.$article->getKey().':submitted:'.$article->submitted_at?->format('U.u'),
            );

            return $article->load($this->detailRelations());
        }, 3);
    }

    public function approve(User $admin, int $articleId): Article
    {
        return DB::transaction(function () use ($admin, $articleId): Article {
            $article = Article::query()->with('category')->lockForUpdate()->findOrFail($articleId);
            if ($article->status !== 'pending_review') {
                throw new ConflictHttpException('Only articles pending review can be approved.');
            }
            $this->validateForPublication($article);
            $article->status = 'published';
            $article->reviewed_by = $admin->getKey();
            $article->reviewed_at = now();
            $article->published_at = now();
            $article->rejection_reason = null;
            $article->save();

            $organizerUser = $article->organizer?->user;
            if ($organizerUser && $organizerUser->status === 'ACTIVE' && ! $article->organizer->admin_blocked) {
                $this->notifications->dispatchSimple(
                    [$organizerUser],
                    'organizer.article.approved',
                    'Article Approved',
                    sprintf('Your article “%s” has been approved and published.', $article->title),
                    'تمت الموافقة على المقال',
                    sprintf('تمت الموافقة على مقالك «%s» ونشره.', $article->title),
                    'article',
                    $article->getKey(),
                    'article:'.$article->getKey().':approved:'.$article->submitted_at?->format('U.u'),
                    (int) $admin->getKey(),
                );
            }

            return $article->load($this->detailRelations());
        }, 3);
    }

    public function reject(User $admin, int $articleId, string $reason): Article
    {
        return DB::transaction(function () use ($admin, $articleId, $reason): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($articleId);
            if ($article->status !== 'pending_review') {
                throw new ConflictHttpException('Only articles pending review can be rejected.');
            }
            $article->status = 'rejected';
            $article->reviewed_by = $admin->getKey();
            $article->reviewed_at = now();
            $article->rejection_reason = $reason;
            $article->published_at = null;
            $article->is_featured = false;
            $article->save();

            $organizerUser = $article->organizer?->user;
            if ($organizerUser && $organizerUser->status === 'ACTIVE' && ! $article->organizer->admin_blocked) {
                $this->notifications->dispatchSimple(
                    [$organizerUser],
                    'organizer.article.rejected',
                    'Article Needs Changes',
                    sprintf('Your article “%s” was not approved. Please review it and make the requested changes.', $article->title),
                    'المقال يحتاج إلى تعديلات',
                    sprintf('لم تتم الموافقة على مقالك «%s». يُرجى مراجعته وإجراء التعديلات المطلوبة.', $article->title),
                    'article',
                    $article->getKey(),
                    'article:'.$article->getKey().':rejected:'.$article->submitted_at?->format('U.u'),
                    (int) $admin->getKey(),
                );
            }

            return $article->load($this->detailRelations());
        }, 3);
    }

    public function setFeatured(int $articleId, bool $featured): Article
    {
        return DB::transaction(function () use ($articleId, $featured): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($articleId);
            if ($featured && $article->status !== 'published') {
                throw ValidationException::withMessages(['is_featured' => ['Only published articles can be featured.']]);
            }
            $article->is_featured = $featured;
            $article->save();

            return $article->load($this->detailRelations());
        }, 3);
    }

    public function deleteOwned(User $user, int $articleId): void
    {
        DB::transaction(function () use ($user, $articleId): void {
            $article = $this->organizerFor($user)->articles()->lockForUpdate()->findOrFail($articleId);
            $article->is_featured = false;
            $article->save();
            $article->delete();
        }, 3);
    }

    private function notifyArticleModerators(Article $article, int $actorUserId, string $transitionKey): void
    {
        $moderatorIds = User::query()
            ->whereIn('type', ['admin', 'management'])
            ->where('status', 'ACTIVE')
            ->get()
            ->filter(fn (User $candidate) => (int) $candidate->getKey() !== $actorUserId
                && $candidate->hasAdminPermission('content.articles.moderate'))
            ->map(fn (User $candidate) => (int) $candidate->getKey())
            ->values()
            ->all();

        $this->notifications->dispatchSimple(
            $moderatorIds,
            'admin.content.article.submitted',
            'Article Submitted for Review',
            sprintf('“%s” was submitted for moderation.', $article->title),
            'مقال جديد للمراجعة',
            sprintf('تم إرسال «%s» للمراجعة.', $article->title),
            'article',
            $article->getKey(),
            $transitionKey,
            $actorUserId,
        );
    }

    private function fillArticle(Article $article, array $data, ?string &$newPath): void
    {
        $cover = $data['cover'] ?? null;
        unset($data['cover']);
        if (array_key_exists('description', $data)) {
            $data['description'] = $this->sanitizer->sanitize($data['description']);
        }

        if (array_key_exists('redirect_type', $data)) {
            if ($data['redirect_type'] === null) {
                $data['redirect_player_id'] = null;
                $data['redirect_competition_id'] = null;
            } elseif ($data['redirect_type'] === 'player') {
                $data['redirect_competition_id'] = null;
            } else {
                $data['redirect_player_id'] = null;
            }
        }

        foreach (['redirect_type', 'redirect_player_id', 'redirect_competition_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $article->{$field} = $data[$field];
                unset($data[$field]);
            }
        }

        $article->fill($data);
        if ($article->isDirty('title') || ! $article->slug) {
            $article->slug = $article->title ? $this->uniqueArticleSlug($article->title, $article->getKey()) : null;
        }

        if ($cover instanceof UploadedFile) {
            if (! $newPath) {
                $path = $cover->store('articles', 'uploads');
                if (! is_string($path) || $path === '') {
                    throw new \RuntimeException('Unable to store article cover image.');
                }
                $newPath = $path;
            }
            $article->setAttribute('cover', $newPath);
        }

        if ($article->redirect_type === 'player' && $article->redirect_player_id !== null) {
            $isPublicPlayer = Player::query()
                ->whereKey($article->redirect_player_id)
                ->where('is_placeholder', false)
                ->whereHas('user', fn (Builder $users) => $users->where('is_placeholder', false))
                ->exists();
            if (!$isPublicPlayer) {
                throw ValidationException::withMessages([
                    'redirect_player_id' => 'Choose an existing public player for this redirect.',
                ]);
            }
        }
    }

    private function validateForPublication(Article $article): void
    {
        $errors = [];
        if (! is_string($article->title) || trim($article->title) === '') {
            $errors['title'][] = 'A title is required before submitting an article.';
        }
        $category = $article->article_category_id
            ? ArticleCategory::query()->lockForUpdate()->find($article->article_category_id)
            : null;
        if (! $category || ! $category->is_active) {
            $errors['article_category_id'][] = 'An active article category is required.';
        }
        if (! $this->sanitizer->hasMeaningfulText($article->description)) {
            $errors['description'][] = 'Article content must contain readable text.';
        }
        $coverPath = $article->getRawOriginal('cover') ?? $article->getAttributes()['cover'] ?? null;
        if (! $coverPath || ! Storage::disk('uploads')->exists($coverPath)) {
            $errors['cover'][] = 'A valid cover image is required before submission.';
        }

        $this->validateRedirectTarget($article, $errors);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function validateRedirectTarget(Article $article, array &$errors): void
    {
        $type = $article->redirect_type;
        if ($type === null) {
            if ($article->redirect_player_id !== null || $article->redirect_competition_id !== null) {
                $errors['redirect_type'][] = 'A redirect target requires a matching redirect type.';
            }

            return;
        }
        if ($type === 'player') {
            $redirectPlayer = $article->redirect_player_id
                ? Player::query()->where('is_placeholder', false)->whereHas('user', fn (Builder $users) => $users->where('is_placeholder', false))
                    ->lockForUpdate()->find($article->redirect_player_id)
                : null;
            if (! $redirectPlayer) {
                $errors['redirect_player_id'][] = 'Choose an existing public player for this redirect.';
            }
            if ($article->redirect_competition_id !== null) {
                $errors['redirect_competition_id'][] = 'Only one redirect target may be set.';
            }

            return;
        }

        if (! $article->redirect_competition_id) {
            $errors['redirect_competition_id'][] = 'Choose a competition for this redirect.';

            return;
        }
        $competition = Competition::query()->lockForUpdate()->find($article->redirect_competition_id);
        $expectedType = $type === 'tournament' ? 'tournament' : 'league';
        if (! $competition || $competition->type !== $expectedType) {
            $errors['redirect_competition_id'][] = 'The selected competition does not match the redirect type.';

            return;
        }
        if ($competition->status !== 'published' || ! in_array($competition->visibility, ['public', 'unlisted'], true)) {
            $errors['redirect_competition_id'][] = 'The selected competition is not publicly accessible.';
        }
        if ($article->redirect_player_id !== null) {
            $errors['redirect_player_id'][] = 'Only one redirect target may be set.';
        }
    }

    private function organizerFor(User $user): Organizer
    {
        if (! $user->is_organizer) {
            abort(403);
        }

        return $user->organizer()->firstOrFail();
    }

    private function applyManagementFilters(Builder $query, array $filters): void
    {
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['article_category_id'])) {
            $query->where('article_category_id', $filters['article_category_id']);
        }
        if (isset($filters['search'])) {
            $query->where('title', 'like', '%'.$filters['search'].'%');
        }
    }

    private function selectManagementListColumns(Builder $query): void
    {
        $query->select([
            'id', 'organizer_id', 'article_category_id', 'title', 'slug', 'cover', 'is_featured',
            'status', 'submitted_at', 'reviewed_at', 'reviewed_by', 'rejection_reason',
            'published_at', 'created_at',
        ])->selectRaw('SUBSTRING(description, 1, 4096) AS description');
    }

    private function uniqueArticleSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = Str::limit($base, 220, '');
        $suffix = 2;

        while (Article::withTrashed()->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $tail = '-'.$suffix++;
            $slug = Str::limit($base, 220 - strlen($tail), '').$tail;
        }

        return $slug;
    }

    private function isUniqueConflict(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return in_array($sqlState, ['23000', '19'], true)
            && str_contains(strtolower($exception->getMessage()), 'slug');
    }

    private function detailRelations(): array
    {
        return [
            'category:id,name,slug',
            'organizer:id,name,logo',
            'reviewer:id,name',
        ];
    }

    private function deleteStoredFiles(array $paths): void
    {
        $paths = array_values(array_filter($paths, fn ($path) => is_string($path) && $path !== ''));
        if ($paths !== []) {
            Storage::disk('uploads')->delete($paths);
        }
    }
}
