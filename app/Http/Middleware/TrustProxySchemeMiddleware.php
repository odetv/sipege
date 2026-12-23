<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class TrustProxySchemeMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $appUrl = (string) config('app.url');
        $cfVisitorHttps = str_contains(strtolower((string) $request->header('CF-Visitor', '')), '"https"');

        if (str_starts_with($appUrl, 'https://') || $request->isSecure() || ($cfVisitorHttps && $request->isFromTrustedProxy())) {
            URL::forceScheme('https');
        } elseif (!app()->runningUnitTests()) {
            URL::forceScheme('http');
        }

        return $next($request);
    }
}
