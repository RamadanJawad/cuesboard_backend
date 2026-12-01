<div class="panel-header role-form-header">
    <span class="role-form-header-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
    <div><h2>Role configuration</h2><p>Set a clear name, then choose only the access this role needs.</p></div>
</div>

<div class="panel-body role-form-body">
    <section class="role-details-section" aria-labelledby="role-details-heading">
        <div class="role-form-section-heading">
            <span class="role-form-section-icon">@include('admin.overview._icon', ['name' => 'badge'])</span>
            <div><h3 id="role-details-heading">Role details</h3><p>Use a recognizable name and a short purpose for this role.</p></div>
        </div>
        <div class="role-details-grid">
            <label class="role-form-field">
                <span class="role-form-label">Role name <span aria-hidden="true">*</span></span>
                <input class="field" name="name" maxlength="120" required value="{{ old('name', $role->name ?? '') }}" placeholder="e.g. Tournament coordinator" autocomplete="off">
            </label>
            <label class="role-form-field">
                <span class="role-form-label">Description <span class="role-optional-label">Optional</span></span>
                <textarea class="field" name="description" rows="3" maxlength="2000" placeholder="Describe the access this role is intended to provide">{{ old('description', $role->description ?? '') }}</textarea>
            </label>
        </div>
    </section>

    <section class="role-permissions-section" aria-labelledby="role-permissions-heading">
        <div class="role-permissions-heading">
            <div class="role-form-section-heading">
                <span class="role-form-section-icon">@include('admin.overview._icon', ['name' => 'shield'])</span>
                <div><h2 id="role-permissions-heading">Permissions</h2><p>Choose the actions available to accounts assigned this role. Leaving every option unchecked clears the role’s permissions.</p></div>
            </div>
            <span class="role-permission-total">{{ collect($permissionGroups)->flatten(1)->count() }} available</span>
        </div>

        @php($selectedPermissions = old('permissions', $selectedPermissions ?? []))
        <div class="role-permission-groups">
            @foreach($permissionGroups as $group => $permissions)
                <section class="role-permission-group" aria-labelledby="role-permission-group-{{ \Illuminate\Support\Str::slug($group) }}">
                    <header class="role-permission-group-header">
                        <span class="role-group-icon">@include('admin.overview._icon', ['name' => 'layers'])</span>
                        <div><h3 id="role-permission-group-{{ \Illuminate\Support\Str::slug($group) }}">{{ $group }}</h3><p>{{ count($permissions) }} {{ count($permissions) === 1 ? 'permission' : 'permissions' }}</p></div>
                    </header>
                    <div class="role-permission-grid">
                        @foreach($permissions as $key => $permission)
                            <label class="role-permission-option">
                                <input type="checkbox" name="permissions[]" value="{{ $key }}" @checked(in_array($key, $selectedPermissions, true))>
                                <span class="role-permission-copy">
                                    <strong>{{ $permission['label'] }}</strong>
                                    <small>{{ $permission['description'] }}</small>
                                    <code>{{ $key }}</code>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </section>

    <div class="role-form-footer">
        <span class="role-form-footer-note">@include('admin.overview._icon', ['name' => 'shield'])<span>Changes apply to accounts assigned this role.</span></span>
        <div class="role-form-actions"><a class="btn" href="{{ route('admin.roles.index') }}">Cancel</a><button class="btn btn-primary" type="submit">@include('admin.overview._icon', ['name' => 'check'])<span>{{ $submitLabel }}</span></button></div>
    </div>
</div>
