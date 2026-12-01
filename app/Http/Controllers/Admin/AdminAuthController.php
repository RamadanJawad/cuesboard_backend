<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Support\AdminNavigation;

class AdminAuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check() && in_array(Auth::user()->type, ['admin', 'management'], true) && Auth::user()->status === 'ACTIVE') {
            return redirect()->to(AdminNavigation::landingUrl(Auth::user()));
        }

        return view('admin.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match an active Admin or Management account.']);
        }

        if (! in_array(Auth::user()->type, ['admin', 'management'], true) || Auth::user()->status !== 'ACTIVE') {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'These credentials do not match an active Admin or Management account.']);
        }

        $request->session()->regenerate();

        return redirect()->to(AdminNavigation::intendedLandingUrl($request, Auth::user()));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
