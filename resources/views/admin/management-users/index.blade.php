@extends('admin.layout')

@section('title', 'Management users')

@section('content')
@php
    $visibleUsers = $users->getCollection();
    $activeOnPage = $visibleUsers->where('status', 'ACTIVE')->count();
    $usersWithRolesOnPage = $visibleUsers->filter(fn ($user) => $user->adminRoles->isNotEmpty())->count();
    $hasFilters = request()->filled('q') || request()->filled('status');
@endphp

<div class="staff-page">
    <div class="staff-heading page-heading">
        <div>
            <p class="eyebrow">PLATFORM SECURITY</p>
            <h1>Management users</h1>
            <p>Create and maintain staff accounts with role-based dashboard access.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.management-users.create') }}">
            @include('admin.overview._icon', ['name' => 'plus'])
            <span>Create Management account</span>
        </a>
    </div>

    <section class="staff-metrics" aria-label="Management account overview">
        <article class="staff-metric-card">
            <span class="staff-metric-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
            <span class="staff-metric-copy"><small>{{ $hasFilters ? 'Matching accounts' : 'Management accounts' }}</small><strong>{{ $users->total() }}</strong></span>
            <span class="staff-metric-note">{{ $users->total() === 1 ? 'account' : 'accounts' }}</span>
        </article>
        <article class="staff-metric-card">
            <span class="staff-metric-icon">@include('admin.overview._icon', ['name' => 'check'])</span>
            <span class="staff-metric-copy"><small>Active on this page</small><strong>{{ $activeOnPage }}</strong></span>
            <span class="staff-metric-note">of {{ $visibleUsers->count() }} shown</span>
        </article>
        <article class="staff-metric-card">
            <span class="staff-metric-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
            <span class="staff-metric-copy"><small>With assigned roles</small><strong>{{ $usersWithRolesOnPage }}</strong></span>
            <span class="staff-metric-note">of {{ $visibleUsers->count() }} shown</span>
        </article>
    </section>

    <section class="panel staff-directory-panel">
        <div class="panel-header staff-panel-header">
            <div class="staff-section-title">
                <span class="staff-section-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
                <div><h2>Staff directory</h2><p>Only active accounts with assigned roles can access protected dashboard sections.</p></div>
            </div>
            <span class="count-pill">{{ $users->total() }} {{ $users->total() === 1 ? 'account' : 'accounts' }}</span>
        </div>

        <form method="GET" class="staff-filters" role="search">
            <label class="staff-search-field">
                <span class="staff-search-icon">@include('admin.overview._icon', ['name' => 'search'])</span>
                <span class="sr-only">Search staff</span>
                <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="Search by name or email">
            </label>
            <label class="staff-status-field">
                <span class="sr-only">Filter by account status</span>
                <select class="select" name="status">
                    <option value="">All statuses</option>
                    <option value="ACTIVE" @selected(request('status')==='ACTIVE')>Active</option>
                    <option value="BLOCKED" @selected(request('status')==='BLOCKED')>Inactive</option>
                </select>
            </label>
            <button class="btn btn-primary staff-filter-button" type="submit">@include('admin.overview._icon', ['name' => 'filter'])<span>Apply filters</span></button>
            @if($hasFilters)
                <a class="btn staff-clear-button" href="{{ route('admin.management-users.index') }}">Clear</a>
            @endif
        </form>

        <div class="table-responsive">
            <table class="admin-table staff-table">
                <thead><tr><th>Staff member</th><th>Status</th><th>Roles</th><th>Effective permissions</th><th class="staff-actions-heading">Actions</th></tr></thead>
                <tbody>
                @forelse($users as $user)
                    @php $permissionCount = count($user->adminPermissionKeys()); @endphp
                    <tr>
                        <td><div class="staff-account">
                            <span class="staff-avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                            <span class="staff-account-copy"><strong>{{ $user->name }}</strong><small>{{ $user->email }}</small></span>
                        </div></td>
                        <td><span class="staff-status-pill {{ $user->status === 'ACTIVE' ? 'is-active' : 'is-inactive' }}"><span></span>{{ $user->status === 'ACTIVE' ? 'Active' : 'Inactive' }}</span></td>
                        <td><div class="staff-role-list">
                            @forelse($user->adminRoles as $role)
                                <span class="staff-role-chip">@include('admin.overview._icon', ['name' => 'shield'])<span>{{ $role->name }}</span></span>
                            @empty
                                <span class="staff-no-role">No roles assigned</span>
                            @endforelse
                        </div></td>
                        <td><span class="staff-permission-count">{{ $permissionCount }}</span><span class="staff-permission-label">{{ $permissionCount === 1 ? 'permission' : 'permissions' }}</span></td>
                        <td class="staff-actions-cell"><div class="admin-row-actions">
                            <a class="btn btn-small staff-icon-action" href="{{ route('admin.management-users.edit',$user) }}" aria-label="Edit {{ $user->name }}" title="Edit account">@include('admin.overview._icon', ['name' => 'edit'])</a>
                            <a class="btn btn-small staff-icon-action" href="{{ route('admin.roles.index') }}" aria-label="Manage roles for {{ $user->name }}" title="Manage roles">@include('admin.overview._icon', ['name' => 'shield'])</a>
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="staff-empty-state">
                        <span class="staff-empty-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
                        <strong>{{ $hasFilters ? 'No accounts match these filters' : 'No Management accounts yet' }}</strong>
                        <span>{{ $hasFilters ? 'Try a different name, email, or account status.' : 'Create a staff account, then assign its access from Roles & access.' }}</span>
                        @if(!$hasFilters)<a class="btn btn-small btn-primary" href="{{ route('admin.management-users.create') }}">@include('admin.overview._icon', ['name' => 'plus'])<span>Create Management account</span></a>@endif
                    </div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <x-admin.pagination :paginator="$users" noun="Management accounts" />
    </section>
</div>
@endsection
