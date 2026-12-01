@extends('admin.layout')
@section('title','Review article')
@section('content')
<div class="page-heading">
    <div>
        <div class="eyebrow">Content management / Review</div>
        <h1>{{ $article->title ?: 'Untitled article' }}</h1>
        <p>Submitted by {{ $article->organizer?->name ?? 'Unknown Organizer' }} · {{ $article->submitted_at?->format('M j, Y') ?? 'Not submitted' }}</p>
    </div>
    
</div>
<div class="detail-layout">
    <section class="panel">
        <div class="panel-header">
            <h2>Article content</h2>
            <span class="badge {{ $article->status==='published'?'badge-green':($article->status==='pending_review'?'badge-gold':'') }}">{{ str($article->status)->replace('_',' ')->title() }}</span>
        </div>
        <div class="panel-body">
            @if($article->cover)<div class="article-review-cover"><img src="{{ $article->cover }}" alt="Cover image for {{ $article->title ?: 'Untitled article' }}"></div>@endif
            <div class="secondary">{{ $article->category?->name ?? 'Uncategorized' }} · {{ $article->slug }}</div>
            <article style="line-height:1.75;margin-top:18px">{!! $article->description !!}</article>
        </div>
    </section>
    <aside class="panel">
        <div class="panel-header"><h2>Moderation</h2></div>
        <div class="panel-body">
            <dl class="kv-list">
                <dt>Organizer</dt><dd>{{ $article->organizer?->name ?? '—' }}</dd>
                <dt>Featured</dt><dd>{{ $article->is_featured?'Yes':'No' }}</dd>
                <dt>Reviewed</dt><dd>{{ $article->reviewed_at?->format('M j, Y H:i') ?? '—' }}</dd>
                <dt>Rejection note</dt><dd>{{ $article->rejection_reason ?: '—' }}</dd>
            </dl>
            <hr style="border:0;border-top:1px solid var(--line);margin:20px 0">
            @if($article->status==='pending_review')@can('content.articles.moderate')
                <form method="POST" action="{{ route('admin.content.articles.approve',$article) }}" data-confirm data-confirm-title="Approve and publish {{ $article->title ?: 'this Article' }}?" data-confirm-text="This Article will become publicly visible." data-confirm-button="Approve and publish">
                    @csrf<button class="btn btn-primary" style="width:100%;margin-bottom:10px" type="submit">Approve and publish</button>
                </form>
                <form method="POST" action="{{ route('admin.content.articles.reject',$article) }}" data-confirm data-confirm-title="Reject {{ $article->title ?: 'this Article' }}?" data-confirm-text="The Organizer will need to correct the Article and submit it again." data-confirm-button="Reject Article">
                    <input class="field" name="reason" placeholder="Reason for rejection" required maxlength="5000" style="margin-bottom:9px">
                    @csrf<button class="btn btn-danger" style="width:100%" type="submit">Reject with feedback</button>
                </form>
            @endcan @endif
            @if($article->status==='published')@can('content.articles.feature')
                <form method="POST" action="{{ route('admin.content.articles.featured',$article) }}" data-confirm data-confirm-title="{{ $article->is_featured?'Remove this Article from featured content?':'Feature this Article?' }}" data-confirm-text="This changes the Article's prominence on public surfaces." data-confirm-button="{{ $article->is_featured?'Unfeature':'Feature' }}" style="margin-top:14px">
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_featured" value="{{ $article->is_featured?0:1 }}">
                    <button class="btn" style="width:100%" type="submit">{{ $article->is_featured?'Unfeature Article':'Feature Article' }}</button>
                </form>
            @endcan @endif
            @can('content.articles.delete')
            <form method="POST" action="{{ route('admin.content.articles.destroy',$article) }}" data-confirm data-confirm-title="Delete this Article?" data-confirm-text="This soft-deletes the Article and removes it from public listings." data-confirm-phrase="DELETE" data-confirm-button="Delete Article" style="margin-top:14px">
                @csrf @method('DELETE')<input type="hidden" name="return_to" value="{{ \App\Support\AdminNavigation::backUrl(request()) }}"><button class="btn btn-danger" style="width:100%" type="submit">Delete Article</button>
            </form>
            @endcan
        </div>
    </aside>
</div>
@endsection
