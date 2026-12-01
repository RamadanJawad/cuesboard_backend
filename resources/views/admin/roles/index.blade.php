@extends('admin.layout')

@section('title', 'Roles & access')

@section('content')
@php
    $customRoleCount = $roles->filter(fn ($role) => ! $role->is_system)->count();
    $assignedAccountCount = $managementUsers->filter(fn ($management) => $management->adminRoles->isNotEmpty())->count();
@endphp

<div class="roles-page">
    <div class="roles-heading page-heading">
        <div class="roles-heading-copy">
            <p class="eyebrow">PLATFORM SECURITY</p>
            <h1>Roles &amp; access</h1>
            <p>Manage what Management accounts can see and do across CueBoard.</p>
        </div>
        @if(auth()->user()->type === 'admin')
            <a class="btn btn-primary" href="{{ route('admin.roles.create') }}">
                @include('admin.overview._icon', ['name' => 'plus'])
                <span>Create role</span>
            </a>
        @endif
    </div>

    <section class="roles-metrics" aria-label="Access overview">
        <article class="roles-metric-card">
            <span class="roles-metric-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
            <span class="roles-metric-copy"><small>Roles</small><strong>{{ $roles->count() }}</strong></span>
            <span class="roles-metric-note">{{ $customRoleCount }} custom</span>
        </article>
        <article class="roles-metric-card">
            <span class="roles-metric-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
            <span class="roles-metric-copy"><small>Management accounts</small><strong>{{ $managementUsers->count() }}</strong></span>
            <span class="roles-metric-note">{{ $assignedAccountCount }} with roles</span>
        </article>
        <article class="roles-metric-card roles-metric-note-card">
            <span class="roles-metric-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
            <span class="roles-metric-copy"><small>Access policy</small><strong>Least privilege</strong></span>
            <span class="roles-metric-note">System roles are protected</span>
        </article>
    </section>

    <section class="panel roles-panel">
        <div class="panel-header roles-panel-header">
            <div class="roles-section-title">
                <span class="roles-section-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
                <div><h2>Management roles</h2><p>Role permissions define access to Admin modules and operations.</p></div>
            </div>
            <span class="count-pill">{{ $roles->count() }} roles</span>
        </div>
        <div class="table-responsive">
            <table class="admin-table roles-table">
                <thead><tr><th>Role</th><th>Permissions</th><th>Management accounts</th><th>Type</th><th class="roles-actions-heading">Actions</th></tr></thead>
                <tbody>
                @forelse($roles as $role)
                    <tr>
                        <td>
                            <div class="roles-identity">
                                <span class="roles-row-icon">@include('admin.overview._icon', ['name' => $role->is_system ? 'shield' : 'badge'])</span>
                                <span class="roles-identity-copy"><strong>{{ $role->name }}</strong><small>{{ $role->description ?: 'No description provided.' }}</small></span>
                            </div>
                        </td>
                        <td><span class="roles-number">{{ $role->permissions_count }}</span><span class="roles-cell-caption">{{ $role->permissions_count === 1 ? 'permission' : 'permissions' }}</span></td>
                        <td><span class="roles-number">{{ $role->users_count }}</span><span class="roles-cell-caption">{{ $role->users_count === 1 ? 'account' : 'accounts' }}</span></td>
                        <td><span class="roles-type-pill {{ $role->is_system ? 'is-system' : 'is-custom' }}"><span></span>{{ $role->is_system ? 'System' : 'Custom' }}</span></td>
                        <td class="roles-actions-cell"><div class="admin-row-actions">
                            @if(auth()->user()->type === 'admin')
                                @if(!$role->is_system && !in_array($role->slug,['admin','super-admin'],true) && $assignableRoles->contains('id', $role->id))
                                    <a class="btn btn-small roles-icon-action" href="{{ route('admin.roles.edit', $role) }}" aria-label="Edit {{ $role->name }}" title="Edit role">@include('admin.overview._icon', ['name' => 'edit'])<span>Edit</span></a>
                                @else
                                    <span class="roles-protected-note">@include('admin.overview._icon', ['name' => 'shield'])<span>Protected</span></span>
                                @endif
                                @if(!$role->is_system && !in_array($role->slug,['admin','super-admin'],true))
                                    <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" data-confirm data-confirm-title="Delete {{ $role->name }}?" data-confirm-text="Roles assigned to Management accounts cannot be removed." data-confirm-button="Delete role">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-small btn-danger roles-icon-action roles-delete-action" type="submit" aria-label="Delete {{ $role->name }}" title="Delete role">@include('admin.overview._icon', ['name' => 'trash'])</button>
                                    </form>
                                @endif
                            @endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="roles-empty-state"><span class="roles-empty-icon">@include('admin.overview._icon', ['name' => 'shield'])</span><strong>No roles configured</strong><span>Roles will appear here when they are available.</span></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if(auth()->user()->type === 'admin')
        <section class="panel roles-panel roles-assignments-panel">
            <div class="panel-header roles-panel-header">
                <div class="roles-section-title">
                    <span class="roles-section-icon">@include('admin.overview._icon', ['name' => 'users'])</span>
                    <div><h2>Management assignments</h2><p>Assign roles to each account; effective access combines all assigned roles.</p></div>
                </div>
                <span class="count-pill">{{ $managementUsers->count() }} accounts</span>
            </div>
            <div class="table-responsive">
                <table class="admin-table roles-table roles-assignment-table">
                    <thead><tr><th>Management account</th><th>Current roles</th><th>Effective permissions</th><th>Assign roles</th></tr></thead>
                    <tbody>
                    @forelse($managementUsers as $management)
                        @php $effectivePermissionCount = count($management->adminPermissionKeys()); @endphp
                        <tr>
                            <td><div class="roles-account"><span class="roles-account-avatar">{{ mb_strtoupper(mb_substr($management->name, 0, 1)) }}</span><span class="roles-identity-copy"><strong>{{ $management->name }}</strong><small>{{ $management->email }} <span class="roles-status-dot"></span>{{ $management->status }}</small></span></div></td>
                            <td><div class="roles-current-tags">@forelse($management->adminRoles as $assignedRole)<span class="roles-current-tag">{{ $assignedRole->name }}</span>@empty<span class="roles-no-roles">No roles assigned</span>@endforelse</div></td>
                            <td><span class="roles-number">{{ $effectivePermissionCount }}</span><span class="roles-cell-caption">{{ $effectivePermissionCount === 1 ? 'permission' : 'permissions' }}</span></td>
                            <td>
                                <form method="POST" action="{{ route('admin.roles.assign', $management) }}" class="role-assignment-form roles-assignment-form">@csrf @method('PUT')<input type="hidden" name="roles_submitted" value="1">
                                    <div class="roles-assignment-options">
                                        @foreach($assignableRoles as $role)
                                            <label class="role-assignment-option roles-assignment-option"><input type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($management->adminRoles->contains('id', $role->id))><span>{{ $role->name }}</span></label>
                                        @endforeach
                                    </div>
                                    <button class="btn btn-small btn-primary roles-save-button" type="submit">@include('admin.overview._icon', ['name' => 'check'])<span>Save</span></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><div class="roles-empty-state"><span class="roles-empty-icon">@include('admin.overview._icon', ['name' => 'users'])</span><strong>No Management accounts found</strong><span>Create an account from Management users to assign roles.</span><a class="btn btn-small" href="{{ route('admin.management-users.index') }}">Management users</a></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
@endsection
