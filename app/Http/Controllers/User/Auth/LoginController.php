<?php

namespace App\Http\Controllers\User\Auth;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\NewSignIn;
use App\Support\Activity;
use App\Support\Device;
use App\Support\Impersonation;
use App\Support\PendingTwoFactorLogin;
use App\Support\SystemMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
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

        // Check the password without logging in yet: with two-factor login
        // on, nobody is logged in before the code is right too.
        $guard = Auth::guard('web');
        $user = $guard->validate($credentials) ? $guard->getLastAttempted() : null;

        if (! $user instanceof User || ! $user->canLogIn()) {
            return back()
                ->withErrors(['email' => 'Invalid email or password, or the account is suspended or expired.'])
                ->onlyInput('email');
        }

        $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);

        if ($user->hasTwoFactor()) {
            PendingTwoFactorLogin::start($request, 'web', $user, $request->boolean('remember'));

            return redirect()->route('two-factor.challenge');
        }

        $guard->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return self::completeLogin($request, $user);
    }

    /** Cookie that remembers the accounts already used in this browser. */
    private const KNOWN_DEVICE = 'known_device';

    /** After a successful login (password, and the code when asked). */
    public static function completeLogin(Request $request, User $user): RedirectResponse
    {
        // Kept for this session so the panel can show the login before this one.
        $request->session()->put('previous_login', [
            'at' => $user->last_login_at?->toIso8601String(),
            'ip' => $user->last_login_ip,
        ]);

        // A new browser and a new IP address: security email (not on the first login).
        $known = array_filter(explode(',', (string) $request->cookie(self::KNOWN_DEVICE)));
        if ($user->last_login_at !== null && ! in_array((string) $user->id, $known, true) && $user->last_login_ip !== $request->ip()) {
            SystemMail::send($user, new NewSignIn($request->ip(), Device::label($request->userAgent())));
        }
        $known = array_slice(array_values(array_unique([...$known, (string) $user->id])), -20);
        Cookie::queue(self::KNOWN_DEVICE, implode(',', $known), 60 * 24 * 730);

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
