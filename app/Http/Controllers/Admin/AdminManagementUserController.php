<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminManagementUserController extends Controller
{
    public function index(Request $request): View
    {
        $users = User::query()->where('type', 'management')->with('adminRoles.permissions')
            ->when($request->filled('q'), fn ($query) => $query->where(fn ($q) => $q->where('name', 'like', '%'.$request->string('q').'%')->orWhere('email', 'like', '%'.$request->string('q').'%')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderBy('name')->paginate(15)->withQueryString();

        return view('admin.management-users.index', compact('users'));
    }

    public function create(): View
    {
        return view('admin.management-users.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->withoutTrashed(), Rule::unique('users', 'temp_email')->withoutTrashed()],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        $user = User::query()->create([
            'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            'type' => 'management', 'status' => 'ACTIVE', 'email_verified_at' => now(),
        ]);

        return redirect()->route('admin.management-users.edit', $user)->with('success', 'Management account created. Assign one or more roles to grant dashboard permissions.');
    }

    public function edit(User $user): View
    {
        abort_unless($user->type === 'management', 404);
        $user->load('adminRoles.permissions');

        return view('admin.management-users.edit', compact('user'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->type === 'management', 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->withoutTrashed()->ignore($user->id), Rule::unique('users', 'temp_email')->withoutTrashed()->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($user, $data): void {
            $emailChanged = strcasecmp($user->email, $data['email']) !== 0;
            $user->name = $data['name'];
            $user->email = $data['email'];
            if ($emailChanged) {
                $user->email_verified_at = null;
                $user->verification_code = null;
                $user->verification_code_expires_at = null;
            }
            if (! empty($data['password'])) {
                $user->password = $data['password'];
                $user->tokens()->delete();
            }
            $user->save();
        });

        return redirect()->route('admin.management-users.edit', $user)->with('success', 'Management account updated.');
    }

    public function setStatus(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->type === 'management', 404);
        $data = $request->validate(['status' => ['required', Rule::in(['ACTIVE', 'BLOCKED'])]]);
        $user->status = $data['status'];
        $user->save();
        if ($user->status !== 'ACTIVE') {
            $user->tokens()->delete();
        }

        return back()->with('success', $user->status === 'ACTIVE' ? 'Management account activated.' : 'Management account deactivated.');
    }
}
