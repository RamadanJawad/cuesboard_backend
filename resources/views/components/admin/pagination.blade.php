@props(['paginator', 'noun' => 'results'])
@php
    $start = $paginator->firstItem() ?? 0;
    $end = $paginator->lastItem() ?? 0;
    $pages = $paginator->getUrlRange(max(1, $paginator->currentPage() - 2), min($paginator->lastPage(), $paginator->currentPage() + 2));
@endphp
<div class="admin-pagination" role="navigation" aria-label="{{ ucfirst($noun) }} pagination">
    <p class="admin-pagination-summary">Showing <strong>{{ number_format($start) }}–{{ number_format($end) }}</strong> of <strong>{{ number_format($paginator->total()) }}</strong> {{ $noun }}</p>
    @if($paginator->lastPage() > 1)
        <div class="admin-pagination-controls">
            @if($paginator->onFirstPage())<span class="admin-page-control is-disabled" aria-disabled="true">Previous</span>@else<a class="admin-page-control" rel="prev" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
            @if($paginator->currentPage() > 3)<a class="admin-page-number" href="{{ $paginator->url(1) }}">1</a><span class="admin-page-ellipsis" aria-hidden="true">…</span>@endif
            @foreach($pages as $page => $url)
                @if($page === $paginator->currentPage())<span class="admin-page-number is-current" aria-current="page">{{ $page }}</span>@else<a class="admin-page-number" href="{{ $url }}">{{ $page }}</a>@endif
            @endforeach
            @if($paginator->currentPage() < $paginator->lastPage() - 2)<span class="admin-page-ellipsis" aria-hidden="true">…</span><a class="admin-page-number" href="{{ $paginator->url($paginator->lastPage()) }}">{{ $paginator->lastPage() }}</a>@endif
            @if($paginator->hasMorePages())<a class="admin-page-control" rel="next" href="{{ $paginator->nextPageUrl() }}">Next</a>@else<span class="admin-page-control is-disabled" aria-disabled="true">Next</span>@endif
        </div>
    @endif
</div>
