@extends('admin.layout')
@section('title', 'Subscription Packages')
@section('content')
<div class="page-heading">
    <div><div class="eyebrow">Platform management</div><h1>Subscription Packages</h1><p>Manage pricing, package durations, and availability across CueBoard.</p></div>
    @can('subscription_packages.create')<a class="btn btn-primary" href="{{ route('admin.subscription-packages.create', ['return_to' => request()->fullUrl()]) }}">Add Package</a>@endcan
</div>

<section class="panel">
    <form class="toolbar package-filters" method="GET" action="{{ route('admin.subscription-packages.index') }}">
        <input class="field search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search package name" aria-label="Search packages">
        <select class="select" name="group" aria-label="Filter by group"><option value="">All groups</option>@foreach($groups as $key => $label)<option value="{{ $key }}" @selected(($filters['group'] ?? '') === $key)>{{ $label }}</option>@endforeach</select>
        <select class="select" name="status" aria-label="Filter by status"><option value="">Active and inactive</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select>
        <select class="select" name="trial" aria-label="Filter by package type"><option value="">Trial and regular</option><option value="trial" @selected(($filters['trial'] ?? '') === 'trial')>Trial</option><option value="regular" @selected(($filters['trial'] ?? '') === 'regular')>Regular</option></select>
        <button class="btn btn-primary" type="submit">Apply filters</button>
        @if(collect($filters)->except('page')->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty())<a class="btn" href="{{ route('admin.subscription-packages.index') }}">Clear</a>@endif
    </form>

    <div class="table-wrap"><table class="subscription-packages-table">
        <colgroup>
            <col class="package-column-name">
            <col class="package-column-group">
            <col class="package-column-price">
            <col class="package-column-duration">
            <col class="package-column-competitions">
            <col class="package-column-players">
            <col class="package-column-scoreboard">
            <col class="package-column-score-completed">
            <col class="package-column-custom-bracket-seed">
            <col class="package-column-trial">
            <col class="package-column-status">
            <col class="package-column-actions">
        </colgroup>
        <thead><tr><th>Package</th><th>Group</th><th>Price (USD)</th><th>Duration</th><th>Competitions</th><th>Players / competition</th><th>Multiple scoreboard devices</th><th>Set score after match completed</th><th>Custom bracket seeding</th><th>Trial</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($packages as $package)
            <tr>
                <td><span class="primary-cell">{{ $package->name }}</span></td>
                <td>{{ $groups[$package->group_key] ?? $package->group_key }}</td>
                <td class="package-price">${{ number_format((float) $package->price, 2, '.', ',') }}</td>
                <td>{{ $package->duration_value }} {{ \Illuminate\Support\Str::plural($package->duration_unit, $package->duration_value) }}</td>
                <td>{{ $package->number_of_competitions ?? 'Not configured' }}</td>
                <td>{{ $package->max_players_per_competition ?? 'Not configured' }}</td>
                <td>{{ $package->allow_multiple_scoreboard_devices ? 'Allowed' : 'Not allowed' }}</td>
                <td>{{ $package->is_set_score_after_match_completed === null ? 'Not set' : ($package->is_set_score_after_match_completed ? 'Yes' : 'No') }}</td>
                <td>{{ $package->allow_use_customize_bracket_seed === null ? 'Not set' : ($package->allow_use_customize_bracket_seed ? 'Yes' : 'No') }}</td>
                <td><span class="badge {{ $package->is_trial ? 'badge-gold' : '' }}">{{ $package->is_trial ? 'Trial' : 'Regular' }}</span></td>
                <td><span class="badge {{ $package->is_active ? 'badge-green' : 'badge-red' }}">{{ $package->is_active ? 'Active' : 'Inactive' }}</span></td>
                <td><div class="admin-row-actions package-row-actions" role="group" aria-label="Actions for {{ $package->name }}">
                    @can('subscription_packages.update')<x-admin.icon-action icon="edit" label="Edit {{ $package->name }}" :href="route('admin.subscription-packages.edit', ['package' => $package, 'return_to' => request()->fullUrl()])" />@endcan
                    @can('subscription_packages.change_status')
                    <form method="POST" action="{{ route('admin.subscription-packages.status', $package) }}" data-confirm data-confirm-title="{{ $package->is_active ? 'Deactivate' : 'Activate' }} {{ $package->name }}?" data-confirm-text="{{ $package->is_active ? 'This package will remain saved but will no longer appear on the public packages page.' : 'This package will appear on the public packages page.' }}" data-confirm-button="{{ $package->is_active ? 'Deactivate package' : 'Activate package' }}">
                        @csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $package->is_active ? '0' : '1' }}"><x-admin.icon-action :icon="$package->is_active ? 'eye-off' : 'eye'" :label="($package->is_active ? 'Deactivate ' : 'Activate ').$package->name" :variant="$package->is_active ? 'warning' : 'positive'" type="submit" />
                    </form>
                    @endcan
                    @can('subscription_packages.delete')
                    <form method="POST" action="{{ route('admin.subscription-packages.destroy', $package) }}" data-confirm data-confirm-title="Delete {{ $package->name }}?" data-confirm-text="The package will be deleted if no other record references it. Cancel to keep it, or deactivate it instead." data-confirm-button="Confirm Delete" data-confirm-icon="warning">
                        @csrf @method('DELETE')<x-admin.icon-action icon="trash" label="Delete {{ $package->name }}" variant="danger" type="submit" />
                    </form>
                    @endcan
                </div></td>
            </tr>
        @empty
            <tr><td colspan="12" class="package-empty">
                <div class="package-empty-mark" aria-hidden="true">$</div>
                <strong>{{ $packages->total() === 0 && collect($filters)->except('page')->filter(fn ($value) => $value !== null && $value !== '')->isEmpty() ? 'No packages created yet' : 'No packages match these filters' }}</strong>
                <p>{{ $packages->total() === 0 && collect($filters)->except('page')->filter(fn ($value) => $value !== null && $value !== '')->isEmpty() ? 'Create your first package when its name, pricing, and duration are approved.' : 'Try adjusting the search or filters.' }}</p>
                @if($packages->total() === 0 && collect($filters)->except('page')->filter(fn ($value) => $value !== null && $value !== '')->isEmpty())<a class="btn btn-primary" href="{{ route('admin.subscription-packages.create', ['return_to' => request()->fullUrl()]) }}">Add Package</a>@endif
            </td></tr>
        @endforelse
        </tbody>
    </table></div>
    @if($packages->hasPages())<x-admin.pagination :paginator="$packages" noun="subscription packages" />@endif
</section>
@endsection
