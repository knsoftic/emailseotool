<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every request (Phase 9 security test findings):
 *
 * - Plain HTTP on port 80 is sent to the HTTPS address in APP_URL, so a
 *   password is never typed on an unencrypted page. Only when APP_URL is
 *   https and FORCE_HTTPS is on (the default in production). The target
 *   comes from APP_URL, never from the request's Host header.
 * - Browser security headers: no framing by other sites (clickjacking), no
 *   content-type guessing, no full URLs sent to other sites, and no camera,
 *   microphone or location access. A header a response already set is kept.
 */
class SecurityHeaders
{
    /** @var array<string, string> */
    private const HEADERS = [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($target = $this->httpsTarget($request)) {
            // 308 keeps the method and body of a form sent over HTTP.
            return redirect()->to($target, $request->isMethodSafe() ? 301 : 308);
        }

        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }

    private function httpsTarget(Request $request): ?string
    {
        $base = rtrim((string) config('app.url'), '/');

        if (! config('app.force_https') || ! str_starts_with($base, 'https://') || $request->secure()) {
            return null;
        }

        // Only a real plain-HTTP request: behind TLS the port is 443 even when
        // the web server does not pass the HTTPS flag, so this cannot loop.
        // Let's Encrypt checks /.well-known/ over plain HTTP to renew the certificate.
        if ((int) $request->server('SERVER_PORT') !== 80 || $request->is('.well-known/*')) {
            return null;
        }

        return $base.$request->getRequestUri();
    }
}
