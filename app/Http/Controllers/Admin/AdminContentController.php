<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAudit;
use App\Models\Article\Article;
use App\Models\Article\ArticleCategory;
use App\Services\Article\ArticleCategoryService;
use App\Services\Article\ArticleService;
use Illuminate\Http\Request;

class AdminContentController extends Controller
{
    public function __construct(
        private readonly ArticleService $articles,
        private readonly ArticleCategoryService $categories,
    ) {}

    public function approve(Request $request, Article $article)
    {
        $before = ['status' => $article->status];
        $updated = $this->articles->approve($request->user(), $article->id);
        $this->audit($request, 'article.approved', $updated, $before, ['status' => $updated->status]);
        return back()->with('success', 'Article approved and published.');
    }

    public function reject(Request $request, Article $article)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:5000']]);
        $before = ['status' => $article->status];
        $updated = $this->articles->reject($request->user(), $article->id, $data['reason']);
        $this->audit($request, 'article.rejected', $updated, $before, ['status' => $updated->status, 'rejection_reason' => $data['reason']]);
        return back()->with('success', 'Article rejected with feedback.');
    }

    public function feature(Request $request, Article $article)
    {
        $data = $request->validate(['is_featured' => ['required', 'boolean']]);
        $before = ['is_featured' => $article->is_featured];
        $updated = $this->articles->setFeatured($article->id, (bool) $data['is_featured']);
        $this->audit($request, 'article.featured_changed', $updated, $before, ['is_featured' => $updated->is_featured]);
        return back()->with('success', $updated->is_featured ? 'Article featured.' : 'Article unfeatured.');
    }

    public function createCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'slug' => ['nullable', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $category = $this->categories->create($data);
        $this->audit($request, 'article_category.created', $category, null, $category->only(['name','slug','is_active']));
        return back()->with('success', 'Category created.');
    }

    public function updateCategory(Request $request, ArticleCategory $category)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'], 'slug' => ['sometimes', 'nullable', 'string', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'], 'is_active' => ['sometimes', 'boolean'],
        ]);
        $before = $category->only(['name','slug','description','is_active']);
        $updated = $this->categories->update($category, $data);
        $this->audit($request, 'article_category.updated', $updated, $before, $updated->only(['name','slug','description','is_active']));
        return back()->with('success', 'Category updated.');
    }

    private function audit(Request $request, string $action, $target, ?array $before, ?array $after): void
    {
        AdminAudit::create([
            'actor_user_id' => $request->user()->id, 'action' => $action, 'target_type' => $target::class,
            'target_id' => $target->getKey(), 'before_state' => $before, 'after_state' => $after,
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 2000),
        ]);
    }
}
