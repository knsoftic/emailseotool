<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.admin-login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $loggedIn = Auth::guard('admin')->attemptWhen(
            $credentials,
            fn (Admin $admin) => $admin->is_active,
            $request->boolean('remember'),
        );

        if (! $loggedIn) {
            return back()
                ->withErrors(['email' => 'Invalid email or password, or the account is inactive.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        Auth::guard('admin')->user()->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Also closes a user account opened with "Login as user".
        Impersonation::stop();
        Auth::guard('admin')->logout();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
