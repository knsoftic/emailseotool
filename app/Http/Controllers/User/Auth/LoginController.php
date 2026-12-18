<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $loggedIn = Auth::guard('web')->attemptWhen(
            $credentials,
            fn (User $user) => $user->canLogIn(),
            $request->boolean('remember'),
        );

        if (! $loggedIn) {
            return back()
                ->withErrors(['email' => 'Invalid email or password, or the account is suspended or expired.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        $user = Auth::guard('web')->user();

        // Kept for this session so the panel can show the login before this one.
        $request->session()->put('previous_login', [
            'at' => $user->last_login_at?->toIso8601String(),
            'ip' => $user->last_login_ip,
        ]);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        Activity::record($user, 'login', 'Logged in');

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // An admin using "Login as user": back to the admin panel, the user stays logged in elsewhere.
        if (Impersonation::started()) {
            return ImpersonationController::leave($request);
        }

        Auth::guard('web')->logout();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
