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
        if (in_array($request->getHost(), ['localhost', '127.0.0.1'], true)) {
            $root = $request->getSchemeAndHttpHost();
            config(['app.url' => $root]);
            URL::forceRootUrl($root);
            if (!$request->isSecure()) {
                config(['session.secure' => false]);
            }
        }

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
