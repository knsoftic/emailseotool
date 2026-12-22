<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The user panel needs a confirmed login email (auth.verify_email). Not for
 * an admin using "Login as user".
 */
class EnsureEmailIsConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('auth.verify_email') && $user instanceof User && ! Impersonation::active() && ! $user->hasConfirmedEmail()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Confirm your email address first.'], 403)
                : redirect()->guest(route('verification.notice'));
        }

        return $next($request);
    }
}
