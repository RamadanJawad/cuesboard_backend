<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminRole;
use App\Models\User;
use App\Support\AdminPermissionCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminRoleController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.roles.index', [
            'roles' => AdminRole::query()->withCount(['permissions', 'users' => fn ($query) => $query->where('users.type', 'management')])->orderBy('is_system', 'desc')->orderBy('name')->get(),
            'managementUsers' => User::query()->where('type', 'management')->with('adminRoles.permissions')->orderBy('name')->get(),
            'permissionGroups' => AdminPermissionCatalog::grouped(),
            'assignableRoles' => AdminRole::query()->with('permissions')->orderBy('name')->get()
            ->filter(fn (AdminRole $role) => ! in_array($role->slug, ['admin', 'super-admin'], true)
                && $this->roleWithinAuthority($request->user(), $role)),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.roles.create', ['permissionGroups' => $this->visiblePermissionGroups($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedRole($request);
        $role = DB::transaction(function () use ($request, $data) {
            $role = AdminRole::query()->create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);
            $role->permissions()->sync($this->permissionIds($data['permissions'] ?? []));
            return $role;
        });

        return redirect()->route('admin.roles.edit', $role)->with('success', 'Role created.');
    }

    public function edit(Request $request, AdminRole $role): View
    {
        abort_unless($this->roleWithinAuthority($request->user(), $role), 403);
        return view('admin.roles.edit', [
            'role' => $role->load('permissions'),
            'permissionGroups' => $this->visiblePermissionGroups($request->user()),
        ]);
    }

    public function update(Request $request, AdminRole $role): RedirectResponse
    {
        $this->assertEditableRole($role);
        abort_unless($this->roleWithinAuthority($request->user(), $role), 403);
        $data = $this->validatedRole($request, $role);

        DB::transaction(function () use ($role, $data) {
            $role->update([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name'], $role->id),
                'description' => $data['description'] ?? null,
            ]);
            // Missing means preserve; an explicitly empty list intentionally clears permissions.
            if (array_key_exists('permissions', $data)) {
                $role->permissions()->sync($this->permissionIds($data['permissions']));
            }
        });

        return redirect()->route('admin.roles.edit', $role)->with('success', 'Role updated.');
    }

    public function destroy(AdminRole $role): RedirectResponse
    {
        abort_if($role->is_system || in_array($role->slug, ['admin', 'super-admin'], true), 403, 'System and legacy Admin roles cannot be deleted.');
        if ($role->users()->exists()) {
            return back()->with('error', 'This role is assigned to Management accounts. Remove those assignments before deleting it.');
        }
        $role->delete();
        return redirect()->route('admin.roles.index')->with('success', 'Role deleted.');
    }

    public function assign(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->type === 'management', 404);
        if (! $request->exists('roles_submitted')) {
            return back()->with('success', 'No role assignment changes were submitted.');
        }

        $data = $request->validate([
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['integer', 'distinct', Rule::exists('admin_roles', 'id')],
        ]);
        $roles = AdminRole::query()->with('permissions')->whereIn('id', $data['roles'] ?? [])->get();
        foreach ($roles as $role) {
            abort_unless(! in_array($role->slug, ['admin', 'super-admin'], true), 422, 'Legacy Admin roles cannot be assigned to Management accounts.');
            abort_unless($this->roleWithinAuthority($request->user(), $role), 403, 'You cannot assign a role with permissions beyond your own authority.');
        }

        DB::transaction(function () use ($user, $roles) {
            $target = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $target->adminRoles()->sync($roles->modelKeys());
        });

        return back()->with('success', 'Management roles updated.');
    }

    /** @return array<string, mixed> */
    private function validatedRole(Request $request, ?AdminRole $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('admin_roles', 'name')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(array_keys(AdminPermissionCatalog::all()))],
        ]);
        return $data;
    }

    private function assertEditableRole(AdminRole $role): void
    {
        abort_if($role->is_system || in_array($role->slug, ['admin', 'super-admin'], true), 403, 'System and legacy Admin roles cannot be edited.');
    }

    private function roleWithinAuthority(User $actor, AdminRole $role): bool
    {
        $allowed = $actor->adminPermissionKeys();
        return $role->permissions->every(fn ($permission) => in_array($permission->key, $allowed, true));
    }

    /** @return array<string, array<string, array{label:string,description:string}>> */
    private function visiblePermissionGroups(User $actor): array
    {
        $allowed = $actor->adminPermissionKeys();
        return collect(AdminPermissionCatalog::grouped())
            ->map(fn ($permissions) => collect($permissions)->only($allowed)->all())
            ->filter()
            ->all();
    }

    /** @param list<string> $keys @return list<int> */
    private function permissionIds(array $keys): array
    {
        return \App\Models\AdminPermission::query()->whereIn('key', $keys)->pluck('id')->all();
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'role';
        if (in_array($base, ['admin', 'super-admin'], true)) {
            $base .= '-management';
        }
        $slug = $base;
        $suffix = 2;
        while (AdminRole::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }
        return $slug;
    }
}
