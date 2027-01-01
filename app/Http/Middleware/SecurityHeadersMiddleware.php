<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Terapkan header keamanan HTTP defensif pada respons web.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if (!$response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        if (!$response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        if (!$response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (!$response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');
        }

        if (!$response->headers->has('Content-Security-Policy')) {
            $response->headers->set(
                'Content-Security-Policy',
                "default-src 'self'; script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' blob: https://static.cloudflareinsights.com; worker-src 'self' blob:; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self' https: blob: data:; frame-src 'self' blob: data:; frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'"
            );
        }

        $cfVisitor = (string) $request->headers->get('CF-Visitor', '');
        $cfVisitorHttps = $cfVisitor !== '' && str_contains(strtolower($cfVisitor), '"scheme":"https"');
        $isHttpsProxy = $request->isFromTrustedProxy() && $cfVisitorHttps;
        $isHttpsAppUrl = str_starts_with(strtolower((string) config('app.url', '')), 'https://');

        if (($request->isSecure() || $isHttpsProxy || $isHttpsAppUrl) && !$response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
