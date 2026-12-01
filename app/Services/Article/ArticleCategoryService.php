<?php

namespace App\Services\Article;

use App\Models\Article\ArticleCategory;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticleCategoryService
{
    public function activeCategories()
    {
        return ArticleCategory::query()
            ->select(['id', 'name', 'slug', 'description', 'is_active'])
            ->withCount(['articles as article_count' => fn ($query) => $query->where('status', 'published')])
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }

    public function adminList(int $perPage = 20): LengthAwarePaginator
    {
        return ArticleCategory::query()
            ->withCount('articles')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function create(array $data): ArticleCategory
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                $category = new ArticleCategory;
                if (isset($data['name'])) {
                    $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']) ?? $data['name']);
                }
                $category->fill($data);
                $category->slug = $this->uniqueSlug($data['slug'] ?? $data['name']);
                $category->is_active = $data['is_active'] ?? true;
                $category->save();

                return $category->refresh();
            } catch (QueryException $exception) {
                $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
                if ($attempt >= 3 || ! in_array($sqlState, ['23000', '19'], true)
                    || ! str_contains(strtolower($exception->getMessage()), 'slug')) {
                    throw $exception;
                }
            }
        }
    }

    public function update(ArticleCategory $category, array $data): ArticleCategory
    {
        if (isset($data['name'])) {
            $data['name'] = trim(preg_replace('/\s+/u', ' ', $data['name']) ?? $data['name']);
        }
        for ($attempt = 0; ; $attempt++) {
            try {
                $category->fill($data);
                if (array_key_exists('slug', $data) || (array_key_exists('name', $data) && ! $category->isDirty('slug'))) {
                    $seed = $data['slug'] ?? $data['name'] ?? $category->name;
                    $category->slug = $this->uniqueSlug($seed, $category->getKey());
                }
                $category->save();

                return $category->refresh();
            } catch (QueryException $exception) {
                $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
                if ($attempt >= 3 || ! in_array($sqlState, ['23000', '19'], true)
                    || ! str_contains(strtolower($exception->getMessage()), 'slug')) {
                    throw $exception;
                }
            }
        }
    }

    public function delete(ArticleCategory $category): void
    {
        try {
            DB::transaction(function () use ($category): void {
                $locked = ArticleCategory::query()->lockForUpdate()->findOrFail($category->getKey());
                if (DB::table('articles')->where('article_category_id', $locked->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'category' => ['Categories referenced by articles cannot be deleted. Deactivate the category instead.'],
                    ]);
                }

                $locked->delete();
            }, 3);
        } catch (QueryException $exception) {
            $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
            if (in_array($sqlState, ['23000', '19'], true)) {
                throw ValidationException::withMessages([
                    'category' => ['Categories referenced by articles cannot be deleted. Deactivate the category instead.'],
                ]);
            }

            throw $exception;
        }
    }

    private function uniqueSlug(string $value, ?int $ignoreId = null): string
    {
        $base = Str::slug($value) ?: 'article-category';
        $slug = Str::limit($base, 180, '');
        $suffix = 2;

        while (ArticleCategory::query()->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists()) {
            $tail = '-'.$suffix++;
            $slug = Str::limit($base, 180 - strlen($tail), '').$tail;
        }

        return $slug;
    }
}
