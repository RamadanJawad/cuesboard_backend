@extends('admin.layout')
@section('title', 'Package Requests')
@section('content')
<div class="package-requests-page">
    <header class="requests-heading">
        <div>
            <div class="requests-eyebrow">Platform management</div>
            <h1>Package requests</h1>
            <p>Review incoming requests and their assignment status.</p>
        </div>
        <div class="requests-heading-mark" aria-hidden="true">
            @include('admin.overview._icon', ['name' => 'card'])
        </div>
    </header>

    <section class="requests-summary" aria-label="Request results summary">
        <div class="requests-summary-item requests-summary-total">
            <span class="requests-summary-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'document'])</span>
            <div><span class="requests-summary-label">Matching requests</span><strong>{{ number_format($requests->total()) }}</strong></div>
        </div>
        <div class="requests-summary-item">
            <span class="requests-summary-label">Showing</span>
            <strong>{{ $requests->firstItem() ?? 0 }}–{{ $requests->lastItem() ?? 0 }} <small>of {{ number_format($requests->total()) }}</small></strong>
        </div>
        <div class="requests-summary-item">
            <span class="requests-summary-label">Status</span>
            <strong>{{ filled($filters['status'] ?? null) ? ucfirst($filters['status']) : 'All statuses' }}</strong>
        </div>
        <div class="requests-summary-item">
            <span class="requests-summary-label">Read state</span>
            <strong>{{ filled($filters['read'] ?? null) ? ucfirst($filters['read']) : 'Read and unread' }}</strong>
        </div>
    </section>

    <section class="requests-panel" aria-labelledby="requests-table-title">
        <div class="requests-panel-heading">
            <div>
                <h2 id="requests-table-title">Request queue</h2>
                <p>Review each request and confirm its assigned package.</p>
            </div>
            <span class="requests-page-count">{{ $requests->currentPage() }} / {{ max(1, $requests->lastPage()) }}</span>
        </div>

        <form class="requests-filters" method="GET" action="{{ route('admin.package-requests.index') }}">
            <label class="requests-search">
                <span aria-hidden="true">@include('admin.overview._icon', ['name' => 'search'])</span>
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search by name or email" aria-label="Search by name or email">
            </label>
            <label class="requests-filter-select">
                <span class="requests-visually-hidden">Filter by status</span>
                <select name="status" aria-label="Filter by status"><option value="">All statuses</option>@foreach(['pending', 'approved', 'rejected'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select>
            </label>
            <label class="requests-filter-select">
                <span class="requests-visually-hidden">Filter by read state</span>
                <select name="read" aria-label="Filter by read state"><option value="">Read and unread</option>@foreach(['read', 'unread'] as $state)<option value="{{ $state }}" @selected(($filters['read'] ?? '') === $state)>{{ ucfirst($state) }}</option>@endforeach</select>
            </label>
            <label class="requests-filter-select requests-package-select">
                <span class="requests-visually-hidden">Filter by requested package</span>
                <select name="package" aria-label="Filter by requested package"><option value="">All packages</option>@foreach($packages as $package)<option value="{{ $package->id }}" @selected((string) ($filters['package'] ?? '') === (string) $package->id)>{{ $package->name }}</option>@endforeach</select>
            </label>
            <button class="requests-apply" type="submit"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'filter'])</span>Apply filters</button>
            @if(collect($filters)->contains(fn ($value) => filled($value)))
                <a class="requests-clear" href="{{ route('admin.package-requests.index') }}">Clear filters</a>
            @endif
        </form>

        <div class="requests-table-wrap">
            <table class="requests-table">
                <thead><tr><th scope="col">Request</th><th scope="col">Package assignment</th><th scope="col">Status</th><th scope="col">Requested</th><th scope="col">Reviewed</th><th scope="col"><span class="requests-visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                @forelse($requests as $record)
                    <tr>
                        <td><div class="requests-user"><span class="requests-id">Request #{{ $record->id }}</span><strong>{{ $record->user?->name ?? 'Unavailable' }}</strong><span>{{ $record->user?->email ?? '—' }}</span></div></td>
                        <td><div class="requests-package-stack"><span><small>Requested</small><strong>{{ $record->package_snapshot['name'] ?? $record->requestedPackage?->name ?? '—' }}</strong></span><span><small>Assigned</small><strong>{{ $record->subscription?->package?->name ?? '—' }}</strong></span></div></td>
                        <td><div class="requests-status-stack"><span class="requests-status is-{{ $record->status }}"><span aria-hidden="true"></span>{{ ucfirst($record->status) }}</span><span class="requests-read {{ $record->read_at ? 'is-read' : 'is-unread' }}">{{ $record->read_at ? 'Read' : 'Unread' }}</span></div></td>
                        <td>{{ $record->created_at?->format('M j, Y') ?? '—' }}</td>
                        <td>{{ $record->reviewed_at?->format('M j, Y') ?? '—' }}</td>
                        <td>
                            <div class="requests-actions">
                                <a class="requests-action-primary" href="{{ route('admin.package-requests.show', $record) }}"><span aria-hidden="true">@include('admin.overview._icon', ['name' => 'eye'])</span>View</a>
                                @can('package_requests.update')
                                    <form method="POST" action="{{ route('admin.package-requests.read', $record) }}">@csrf @method('PATCH')<input type="hidden" name="read" value="{{ $record->read_at ? 0 : 1 }}"><button class="requests-action-secondary" type="submit" aria-label="Mark request {{ $record->id }} {{ $record->read_at ? 'unread' : 'read' }}">@include('admin.overview._icon', ['name' => $record->read_at ? 'eye-off' : 'check'])<span>Mark {{ $record->read_at ? 'unread' : 'read' }}</span></button></form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="requests-empty">
                        <span class="requests-empty-icon" aria-hidden="true">@include('admin.overview._icon', ['name' => 'document'])</span>
                        <strong>No package requests found</strong>
                        <span>{{ collect($filters)->contains(fn ($value) => filled($value)) ? 'Try adjusting or clearing your filters.' : 'New requests will appear here.' }}</span>
                        @if(collect($filters)->contains(fn ($value) => filled($value)))<a href="{{ route('admin.package-requests.index') }}">Clear filters</a>@endif
                    </div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())<div class="requests-pagination"><x-admin.pagination :paginator="$requests" noun="package requests" /></div>@endif
    </section>
</div>
@endsection
