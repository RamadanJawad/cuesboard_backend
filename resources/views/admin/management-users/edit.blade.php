@extends('admin.layout')

@section('title', 'Edit Management account')

@section('content')
@php
    $isActive = $user->status === 'ACTIVE';
    $effectivePermissionKeys = $user->adminPermissionKeys();
@endphp

<div class="staff-edit-page">
    <div class="staff-edit-breadcrumb">
        <a href="{{ route('admin.management-users.index') }}">Management users</a>
        <span aria-hidden="true">/</span>
        <span>{{ $user->name }}</span>
    </div>

    <section class="staff-profile-hero" aria-label="Management account profile">
        <div class="staff-profile-identity">
            <span class="staff-profile-avatar">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            <div class="staff-profile-copy">
                <p class="eyebrow">PLATFORM SECURITY · MANAGEMENT ACCOUNT #{{ $user->id }}</p>
                <h1>{{ $user->name }}</h1>
                <p class="staff-profile-email">@include('admin.overview._icon', ['name' => 'mail'])<span>{{ $user->email }}</span></p>
                <span class="staff-profile-status {{ $isActive ? 'is-active' : 'is-inactive' }}"><span></span>{{ $isActive ? 'Active account' : 'Inactive account' }}</span>
            </div>
        </div>
        <a class="btn staff-edit-back" href="{{ route('admin.management-users.index') }}">@include('admin.overview._icon', ['name' => 'arrow'])<span>Back to Management users</span></a>
    </section>

    <div class="staff-edit-grid">
        <form method="POST" action="{{ route('admin.management-users.update',$user) }}" class="panel staff-edit-details-panel">@csrf @method('PUT')
            <div class="panel-header staff-edit-panel-header">
                <span class="staff-edit-panel-icon">@include('admin.overview._icon', ['name' => 'edit'])</span>
                <div><h2>Account details</h2><p>Changing the email address requires the staff member to verify the new address.</p></div>
                <span class="staff-managed-badge">@include('admin.overview._icon', ['name' => 'shield'])<span>Management</span></span>
            </div>
            <div class="panel-body staff-edit-details-body">
                <div class="staff-edit-fields">
                    <label class="staff-edit-field"><span>Full name <b aria-hidden="true">*</b></span><input class="field" name="name" value="{{ old('name',$user->name) }}" required maxlength="255" autocomplete="name"></label>
                    <label class="staff-edit-field"><span>Email address <b aria-hidden="true">*</b></span><input class="field" type="email" name="email" value="{{ old('email',$user->email) }}" required autocomplete="email"></label>
                    <label class="staff-edit-field"><span>New password <small>Optional</small></span><input class="field" type="password" name="password" minlength="12" autocomplete="new-password" placeholder="Leave blank to keep the current password"><small>@include('admin.overview._icon', ['name' => 'shield'])<span>At least 12 characters. Changing it revokes existing API tokens.</span></small></label>
                    <label class="staff-edit-field"><span>Confirm new password</span><input class="field" type="password" name="password_confirmation" minlength="12" autocomplete="new-password" placeholder="Enter the new password again"></label>
                </div>
                <div class="staff-edit-save-row"><span>@include('admin.overview._icon', ['name' => 'check'])<span>Changes are saved to this account.</span></span><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check'])<span>Save changes</span></button></div>
            </div>
        </form>

        <section class="panel staff-edit-access-panel">
            <div class="panel-header staff-edit-panel-header">
                <span class="staff-edit-panel-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
                <div><h2>Account access</h2><p>Manage sign-in access for this staff account.</p></div>
            </div>
            <div class="panel-body staff-access-body">
                <div class="staff-access-state {{ $isActive ? 'is-active' : 'is-inactive' }}">
                    <span class="staff-access-state-icon">@include('admin.overview._icon', ['name' => $isActive ? 'shield' : 'shield-off'])</span>
                    <div><strong>{{ $isActive ? 'Account is active' : 'Account is inactive' }}</strong><p>{{ $isActive ? 'This account can sign in. Assigned roles determine its dashboard access.' : 'This account cannot sign in while inactive.' }}</p></div>
                </div>
                <form method="POST" action="{{ route('admin.management-users.status',$user) }}" class="staff-access-action-form">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $isActive ? 'BLOCKED' : 'ACTIVE' }}"><button class="btn {{ $isActive ? 'btn-danger' : 'btn-primary' }}" type="submit">@include('admin.overview._icon', ['name' => $isActive ? 'shield-off' : 'check'])<span>{{ $isActive ? 'Deactivate account' : 'Activate account' }}</span></button></form>
                @if($isActive)<p class="staff-access-note">Deactivating the account also revokes its existing API tokens.</p>@endif
            </div>
        </section>

        <section class="panel staff-edit-roles-panel">
            <div class="panel-header staff-edit-panel-header">
                <span class="staff-edit-panel-icon">@include('admin.overview._icon', ['name' => 'badge'])</span>
                <div><h2>Roles and effective permissions</h2><p>Effective permissions are combined from every assigned role. Manage assignments on Roles &amp; access.</p></div>
                <a class="btn btn-small" href="{{ route('admin.roles.index') }}">@include('admin.overview._icon', ['name' => 'shield'])<span>Manage roles</span></a>
            </div>
            <div class="panel-body staff-roles-summary">
                <section class="staff-role-summary-block"><div class="staff-role-summary-heading"><span>@include('admin.overview._icon', ['name' => 'badge'])</span><h3>Assigned roles</h3><span class="count-pill">{{ $user->adminRoles->count() }}</span></div>
                    @if($user->adminRoles->isNotEmpty())<div class="staff-edit-role-chips">@foreach($user->adminRoles as $role)<span class="staff-edit-role-chip">@include('admin.overview._icon', ['name' => 'shield'])<span>{{ $role->name }}</span></span>@endforeach</div>@else<div class="staff-role-empty"><span>No roles assigned</span><small>This account currently has no dashboard permissions.</small></div>@endif
                </section>
                <section class="staff-role-summary-block"><div class="staff-role-summary-heading"><span>@include('admin.overview._icon', ['name' => 'layers'])</span><h3>Effective permissions</h3><span class="count-pill">{{ count($effectivePermissionKeys) }}</span></div>
                    @if($effectivePermissionKeys)<div class="staff-edit-permission-list">@foreach($effectivePermissionKeys as $permission)<span>{{ $permission }}</span>@endforeach</div>@else<div class="staff-role-empty"><span>No effective permissions</span><small>This account cannot access protected dashboard sections.</small></div>@endif
                </section>
            </div>
        </section>
    </div>
</div>
@endsection
