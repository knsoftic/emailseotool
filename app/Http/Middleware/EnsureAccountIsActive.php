<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out an admin or user whose account was deactivated, even if they still
 * have an open session or a "remember me" cookie.
 *
 * Usage: 'active' (user panel) or 'active:admin' (admin panel).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        $account = Auth::guard($guard)->user();

        if ($account && ! $account->is_active) {
            Auth::guard($guard)->logout();
            $request->session()->regenerate(true);
            $request->session()->regenerateToken();

            return redirect()->route($guard === 'admin' ? 'admin.login' : 'login')
                ->withErrors(['email' => 'Your account has been deactivated.']);
        }

        return $next($request);
    }
}
