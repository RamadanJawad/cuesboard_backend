@extends('admin.layout')
@section('title', 'Organizers')
@section('content')
<div class="organizers-directory-page">
    <header class="page-heading organizers-directory-heading">
        <div>
            <div class="eyebrow">Users management / Organizers</div>
            <h1>Organizers</h1>
            <p>Manage Organizer profiles and access while preserving competitions and historical records.</p>
        </div>
        @can('users.create')<a class="btn btn-primary organizers-create-button" href="{{ route('admin.users.create', ['profile_type' => 'organizer', 'return_to' => request()->fullUrl()]) }}">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Create Organizer
        </a>@endcan
    </header>

    @include('admin.partials.user-tabs')

    <section class="organizers-directory-overview" aria-label="Organizer directory overview">
        <div class="organizers-overview-heading">
            <div><h2>Directory overview</h2><p>Select a metric to filter the Organizer list.</p></div>
            <span class="organizers-overview-note">Live account totals</span>
        </div>
        <div class="organizers-kpi-grid">
            @foreach([
                ['Total organizers', 'total', null, 'building'],
                ['Active', 'active', 'active', 'shield'],
                ['Blocked', 'blocked', 'blocked', 'shield-off'],
                ['With competitions', 'competitions', 'competitions', 'trophy'],
                ['With venues', 'venues', 'venues', 'landmark'],
            ] as [$label, $key, $filterKey, $icon])
                <a class="organizers-kpi-card {{ $filter === $filterKey ? 'is-active' : '' }}" href="{{ route('admin.organizers.index', array_filter(['filter' => $filterKey, 'q' => request('q'), 'package_group' => $packageGroup], fn ($value) => $value !== null && $value !== '')) }}" @if($filter === $filterKey) aria-current="true" @endif>
                    <span class="organizers-kpi-icon">@include('admin.overview._icon', ['name' => $icon])</span>
                    <span class="organizers-kpi-copy"><span>{{ $label }}</span><strong>{{ number_format($stats[$key]) }}</strong></span>
                    <span class="organizers-kpi-arrow" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg></span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="organizers-directory-panel" aria-labelledby="organizer-directory-title">
        <div class="organizers-list-heading">
            <div><h2 id="organizer-directory-title">Organizer directory</h2><p>Profiles, linked accounts, and workspace access.</p></div>
            <span class="organizers-result-count"><strong>{{ number_format($organizers->total()) }}</strong> {{ \Illuminate\Support\Str::plural('Organizer', $organizers->total()) }}</span>
        </div>

        <form class="organizers-search-toolbar" method="GET" role="search">
            @if($filter)<input type="hidden" name="filter" value="{{ $filter }}">@endif
            <label class="sr-only" for="organizer-package-group">Filter by subscription package group</label>
            <select class="select organizers-package-filter" id="organizer-package-group" name="package_group">
                <option value="">All package groups</option>
                @foreach($packageGroups as $groupKey => $groupLabel)
                    <option value="{{ $groupKey }}" @selected($packageGroup === $groupKey)>{{ $groupLabel }}</option>
                @endforeach
            </select>
            <label class="organizers-search-field" for="organizer-search">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
                <input id="organizer-search" name="q" value="{{ request('q') }}" placeholder="Search by Organizer or account email" aria-label="Search organizers">
            </label>
            <button class="btn btn-primary" type="submit">Search</button>
            @if(request('q') || $filter || $packageGroup)<a class="btn organizers-clear-button" href="{{ route('admin.organizers.index') }}">Clear filters</a>@endif
        </form>

        <div class="organizers-table-wrap">
            <table class="organizers-table">
                <thead><tr><th>Organizer</th><th>Country</th><th>Package</th><th>Expires</th><th>Competitions</th><th>Management access</th><th class="organizer-actions-heading">Actions</th></tr></thead>
                <tbody>
                @forelse($organizers as $organizer)
                    @php($currentSubscription = $organizer->subscriptions->first())
                    <tr>
                        <td data-label="Organizer">
                            <div class="organizers-table-identity">
                                <span class="organizers-table-avatar">
                                    @if($organizer->logo)<img src="{{ $organizer->logo }}" alt="" loading="lazy">@else<span>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($organizer->name ?: 'O', 0, 1)) }}</span>@endif
                                </span>
                                <span class="organizers-table-copy">
                                    <strong>{{ $organizer->name }}</strong>
                                    <span>{{ $organizer->email ?: 'Contact email not set' }}</span>
                                    <small>Account · {{ $organizer->user?->email ?? 'No linked account' }}</small>
                                </span>
                            </div>
                        </td>
                        <td data-label="Country">
                            @if($organizer->country)<x-admin.country-label :country="$organizer->country" class="organizers-country-name"/><span class="organizers-country-code">{{ $organizer->country->iso2 }}</span>@else<span class="organizers-cell-muted">Not set</span>@endif
                        </td>
                        <td data-label="Package">
                            @if($currentSubscription)
                                <span class="organizers-subscription-package"><span class="organizers-subscription-icon">@include('admin.overview._icon', ['name' => 'card'])</span><strong>{{ $currentSubscription->package?->name ?? 'Package unavailable' }}</strong></span>
                                <span class="organizers-subscription-state">{{ \Illuminate\Support\Str::headline($currentSubscription->status) }}</span>
                            @else
                                <span class="organizers-cell-muted">No active package</span>
                            @endif
                        </td>
                        <td data-label="Expires">
                            @if($currentSubscription?->expires_at)
                                <span class="organizers-expiry-date">{{ $currentSubscription->expires_at->format('M j, Y') }}</span>
                            @elseif($currentSubscription)
                                <span class="organizers-no-expiry">No expiry</span>
                            @else
                                <span class="organizers-cell-muted">—</span>
                            @endif
                        </td>
                        <td data-label="Competitions"><span class="organizers-count"><span class="organizers-count-icon">@include('admin.overview._icon', ['name' => 'trophy'])</span><strong>{{ number_format($organizer->competitions_count) }}</strong><span>{{ \Illuminate\Support\Str::plural('competition', $organizer->competitions_count) }}</span></span></td>
                        <td data-label="Management access">
                            <span class="organizers-access-state {{ $organizer->admin_blocked ? 'is-blocked' : 'is-active' }}"><span aria-hidden="true"></span>{{ $organizer->admin_blocked ? 'Blocked' : 'Active' }}</span>
                            <span class="organizers-access-note">{{ $organizer->admin_blocked ? 'Workspace access paused' : 'Workspace access enabled' }}</span>
                        </td>
                        <td data-label="Actions" class="organizer-actions-cell">
                            <div class="admin-row-actions organizer-row-actions" role="group" aria-label="Actions for {{ $organizer->name }}">
                                @can('organizers.view')<x-admin.icon-action icon="eye" label="View {{ $organizer->name }}" :href="route('admin.organizers.show', ['organizer' => $organizer, 'return_to' => request()->fullUrl()])" />@endcan
                                @can('organizers.update')<x-admin.icon-action icon="edit" label="Edit {{ $organizer->name }} profile" :href="route('admin.organizers.edit', ['organizer' => $organizer, 'return_to' => route('admin.organizers.show', ['organizer' => $organizer, 'return_to' => request()->fullUrl()])])" />@endcan
                                @can('organizers.change_status')
                                @if($organizer->admin_blocked)
                                    <form class="inline-form" method="POST" action="{{ route('admin.organizers.unblock', $organizer) }}" data-confirm data-confirm-title="Restore Organizer access?" data-confirm-text="{{ $organizer->name }} can manage their Organizer workspace again." data-confirm-button="Unblock">@csrf<x-admin.icon-action icon="unlock" label="Unblock {{ $organizer->name }}" variant="positive" type="submit" /></form>
                                @else
                                    <form class="inline-form" method="POST" action="{{ route('admin.organizers.block', $organizer) }}" data-confirm data-confirm-title="Block Organizer access?" data-confirm-text="This disables Organizer management only; Player access and published content remain as they are." data-confirm-button="Block Organizer">@csrf<x-admin.icon-action icon="shield-off" label="Block {{ $organizer->name }}" variant="warning" type="submit" /></form>
                                @endif
                                @endcan
                                @can('organizers.delete')
                                <form class="inline-form" method="POST" action="{{ route('admin.organizers.destroy', $organizer) }}" data-confirm data-confirm-title="Archive {{ $organizer->name }}?" data-confirm-text="The Organizer profile will be soft-deleted. Competitions and historical records stay in the database." data-confirm-phrase="DELETE" data-confirm-button="Archive"><input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">@csrf @method('DELETE')<x-admin.icon-action icon="trash" label="Archive {{ $organizer->name }}" variant="danger" type="submit" /></form>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="organizers-empty-state"><span class="organizers-empty-icon">@include('admin.overview._icon', ['name' => 'building'])</span><strong>No Organizers found</strong><span>Try a different name or email, or clear the active filters.</span>@if(request('q') || $filter || $packageGroup)<a class="btn" href="{{ route('admin.organizers.index') }}">Clear filters</a>@endif</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$organizers" noun="organizers" />
    </section>
</div>
@endsection
