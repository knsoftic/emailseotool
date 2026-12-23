<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware "feature:<key>": beta features are only there for beta
 * testers until the admin makes them public; for others the page does not exist.
 */
class EnsureFeatureAvailable
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(Features::canUse($request->user(), $feature), 404);

        return $next($request);
    }
}
