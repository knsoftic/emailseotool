<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out an admin or user whose account was deactivated (or, for users, has
 * expired), even if they still have an open session or a "remember me" cookie.
 *
 * Usage: 'active' (user panel) or 'active:admin' (admin panel).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        // "Login as user" ends when the admin behind it is logged out or deactivated.
        if ($guard === 'web' && Impersonation::started() && ! Impersonation::active()) {
            Impersonation::stop();
            $request->session()->regenerate(true);
            $request->session()->regenerateToken();

            return redirect()->route('admin.login');
        }

        $account = Auth::guard($guard)->user();

        $reason = match (true) {
            $account === null => null,
            ! $account->is_active => 'Your account has been deactivated.',
            $account instanceof User && $account->isExpired() => 'Your account has expired. Please contact the administrator.',
            default => null,
        };

        if ($reason !== null) {
            Auth::guard($guard)->logout();
            $request->session()->regenerate(true);
            $request->session()->regenerateToken();

            return redirect()->route($guard === 'admin' ? 'admin.login' : 'login')
                ->withErrors(['email' => $reason]);
        }

        return $next($request);
    }
}
