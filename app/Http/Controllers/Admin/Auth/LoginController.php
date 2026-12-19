<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\Impersonation;
use App\Support\PendingTwoFactorLogin;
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

        // Check the password without logging in yet (see the user login).
        $guard = Auth::guard('admin');
        $admin = $guard->validate($credentials) ? $guard->getLastAttempted() : null;

        if (! $admin instanceof Admin || ! $admin->is_active) {
            return back()
                ->withErrors(['email' => 'Invalid email or password, or the account is inactive.'])
                ->onlyInput('email');
        }

        $guard->getProvider()->rehashPasswordIfRequired($admin, $credentials);

        if ($admin->hasTwoFactor()) {
            PendingTwoFactorLogin::start($request, 'admin', $admin, $request->boolean('remember'));

            return redirect()->route('admin.two-factor.challenge');
        }

        $guard->login($admin, $request->boolean('remember'));
        $request->session()->regenerate();

        return self::completeLogin($request, $admin);
    }

    /** After a successful login (password, and the code when asked). */
    public static function completeLogin(Request $request, Admin $admin): RedirectResponse
    {
        $admin->forceFill([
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
