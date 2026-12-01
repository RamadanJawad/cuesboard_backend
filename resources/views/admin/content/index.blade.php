@extends('admin.layout')
@section('title','Content management')
@section('content')
<div class="content-management-page">
    <div class="page-heading content-page-heading">
        <div>
            <div class="eyebrow">Editorial operations</div>
            <h1>Content management</h1>
            <p>Review submissions and organize the editorial catalog.</p>
        </div>
        <span class="content-heading-mark" aria-hidden="true">@include('admin.overview._icon', ['name' => 'document'])</span>
    </div>

    <section class="content-overview" aria-label="Content overview">
        <article class="content-overview-card">
            <span class="content-overview-icon">@include('admin.overview._icon', ['name' => 'document'])</span>
            <span class="content-overview-copy"><span>Articles in view</span><strong>{{ number_format($articles->total()) }}</strong></span>
            <span class="content-overview-note">Filtered submissions</span>
        </article>
        <article class="content-overview-card">
            <span class="content-overview-icon">@include('admin.overview._icon', ['name' => 'folder'])</span>
            <span class="content-overview-copy"><span>Article categories</span><strong>{{ number_format($categories->count()) }}</strong></span>
            <span class="content-overview-note">Editorial topics</span>
        </article>
    </section>

    <section class="panel content-section content-articles-panel">
        <div class="panel-header content-section-heading">
            <div class="content-section-title">
                <span class="content-section-icon">@include('admin.overview._icon', ['name' => 'document'])</span>
                <div><h2>Article review</h2><p>Inspect submissions and keep public content up to date.</p></div>
            </div>
            <span class="content-count-pill">{{ number_format($articles->total()) }} {{ \Illuminate\Support\Str::plural('article', $articles->total()) }}</span>
        </div>
        <form class="toolbar content-filter-toolbar" method="GET" role="search" aria-label="Filter articles">
            <label class="content-search-field">
                <span class="content-search-icon">@include('admin.overview._icon', ['name' => 'search'])</span>
                <span class="sr-only">Search article title</span>
                <input class="field" name="q" value="{{ request('q') }}" placeholder="Search article titles">
            </label>
            <label class="content-status-field">
                <span class="sr-only">Filter by status</span>
                <select class="select" name="status">
                    <option value="">All statuses</option>
                    @foreach(['draft','pending_review','published','rejected'] as $status)
                        <option value="{{ $status }}" @selected(request('status')===$status)>{{ str($status)->replace('_',' ')->title() }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn btn-primary" type="submit"><span>@include('admin.overview._icon', ['name' => 'filter'])</span>Apply filters</button>
            @if(request()->filled('q') || request()->filled('status'))
                <a class="btn content-clear-filter" href="{{ route('admin.content.index') }}">Clear</a>
            @endif
        </form>
        <div class="table-wrap content-table-wrap">
            <table class="content-table">
                <thead><tr><th>Article</th><th>Organizer</th><th>Category</th><th>Status</th><th>Submitted</th><th class="content-actions-heading">Actions</th></tr></thead>
                <tbody>
                    @forelse($articles as $article)
                        <tr>
                            <td data-label="Article">
                                <div class="content-article-identity">
                                    <span class="content-article-cover" aria-hidden="true">
                                        @if($article->cover)
                                            <img src="{{ $article->cover }}" alt="" loading="lazy">
                                        @else
                                            @include('admin.overview._icon', ['name' => 'document'])
                                        @endif
                                    </span>
                                    <span class="content-article-copy">
                                        <span class="content-article-title">{{ $article->title ?: 'Untitled' }}</span>
                                        <span class="secondary content-article-slug">{{ $article->slug ?: 'Article '.$article->id }}</span>
                                    </span>
                                </div>
                            </td>
                            <td data-label="Organizer">
                                @if($article->organizer)
                                    <span class="content-organizer-identity">
                                        <span class="content-organizer-logo" aria-hidden="true">
                                            @if($article->organizer->logo)
                                                <img src="{{ $article->organizer->logo }}" alt="" loading="lazy">
                                            @else
                                                {{ str($article->organizer->name)->squish()->substr(0, 1)->upper() }}
                                            @endif
                                        </span>
                                        <span class="content-organizer-name">{{ $article->organizer->name }}</span>
                                    </span>
                                @else
                                    <span class="secondary">—</span>
                                @endif
                            </td>
                            <td data-label="Category"><span class="content-category-label">{{ $article->category?->name ?? 'Uncategorized' }}</span></td>
                            <td data-label="Status"><span class="badge {{ $article->status==='published'?'badge-green':($article->status==='pending_review'?'badge-gold':($article->status==='rejected'?'badge-red':'')) }}">{{ str($article->status)->replace('_',' ')->title() }}</span></td>
                            <td data-label="Submitted">{{ $article->submitted_at?->format('M j, Y') ?? '—' }}</td>
                            <td data-label="Actions" class="content-actions-cell">
                                <div class="admin-row-actions content-row-actions" role="group" aria-label="Actions for {{ $article->title ?: 'Untitled Article' }}">
                                    @can('content.view')<x-admin.icon-action icon="eye" label="Review {{ $article->title ?: 'Untitled Article' }}" :href="route('admin.content.articles.show',['article'=>$article,'return_to'=>request()->fullUrl()])" />@endcan
                                    @can('content.articles.delete')
                                    <form class="inline-form" method="POST" action="{{ route('admin.content.articles.destroy',$article) }}" data-confirm data-confirm-title="Delete {{ $article->title ?: 'this Article' }}?" data-confirm-text="The Article will be soft-deleted and removed from public listings." data-confirm-phrase="DELETE" data-confirm-button="Delete Article">@csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ request()->fullUrl() }}"><x-admin.icon-action icon="trash" label="Delete {{ $article->title ?: 'Untitled Article' }}" variant="danger" type="submit" /></form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="empty content-empty-state"><span class="content-empty-icon">@include('admin.overview._icon', ['name' => 'search'])</span><strong>No articles found</strong><span>Try changing or clearing the current filters.</span></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$articles" noun="articles" />
    </section>

    <section class="panel content-section content-categories-panel">
            <div class="panel-header content-section-heading">
                <div class="content-section-title"><span class="content-section-icon">@include('admin.overview._icon', ['name' => 'folder'])</span><div><h2>Article categories</h2><p>Group stories into clear topics.</p></div></div>
                <span class="content-count-pill">{{ number_format($categories->count()) }} {{ \Illuminate\Support\Str::plural('category', $categories->count()) }}</span>
            </div>
            @can('content.categories.create')<form class="content-category-create" method="POST" action="{{ route('admin.categories.store') }}">
                @csrf
                <label><span class="sr-only">New category name</span><input class="field" name="name" placeholder="Category name" required maxlength="150"></label>
                <label><span class="sr-only">Optional category slug</span><input class="field" name="slug" placeholder="Optional slug" maxlength="180"></label>
                <button class="btn btn-primary" type="submit"><span>@include('admin.overview._icon', ['name' => 'plus'])</span>Add category</button>
            </form>@endcan
            <div class="table-wrap content-table-wrap">
                <table class="content-table content-category-table">
                    <thead><tr><th>Category</th><th>Articles</th><th>Visibility</th><th class="content-actions-heading">Actions</th></tr></thead>
                    <tbody>
                        @forelse($categories as $category)
                            <tr>
                                <td data-label="Category"><span class="content-category-name">{{ $category->name }}</span><span class="secondary">{{ $category->slug }}</span></td>
                                <td data-label="Articles"><span class="content-article-count">{{ number_format($category->articles_count) }}</span></td>
                                <td data-label="Visibility"><span class="badge {{ $category->is_active?'badge-green':'badge-red' }}">{{ $category->is_active?'Active':'Inactive' }}</span></td>
                                <td data-label="Actions" class="content-actions-cell"><div class="admin-row-actions content-row-actions" role="group" aria-label="Actions for {{ $category->name }}">
                                    @can('content.categories.update')<form class="inline-form" method="POST" action="{{ route('admin.categories.update',$category) }}">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $category->is_active ? 0 : 1 }}"><x-admin.icon-action :icon="$category->is_active ? 'eye-off' : 'eye'" :label="($category->is_active ? 'Deactivate ' : 'Activate ').$category->name" :variant="$category->is_active ? 'warning' : 'positive'" type="submit" /></form>@endcan
                                    @can('content.categories.delete')
                                    <form class="inline-form" method="POST" action="{{ route('admin.categories.destroy',$category) }}" data-confirm data-confirm-title="Delete {{ $category->name }}?" data-confirm-text="Categories with related Articles cannot be deleted. Deactivate those instead." data-confirm-button="Delete category">@csrf @method('DELETE')<x-admin.icon-action icon="trash" label="Delete {{ $category->name }}" variant="danger" type="submit" /></form>
                                    @endcan
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty">No categories are set up.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
    </section>
</div>
@endsection
