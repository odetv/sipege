<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxiesRaw = trim((string) env('TRUSTED_PROXIES', ''));
        if ($trustedProxiesRaw !== '') {
            $proxies = $trustedProxiesRaw === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxiesRaw))));
        } else {
            // Percayai loopback lokal (seperti cloudflared / reverse proxy pada host yang sama)
            $proxies = ['127.0.0.1', '::1'];
        }

        if (!empty($proxies)) {
            $middleware->trustProxies(at: $proxies);
        }

        $middleware->web(prepend: [
            \App\Http\Middleware\TrustProxySchemeMiddleware::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\EnsureNotRestoringSystem::class,
            \App\Http\Middleware\EnsureAccountIsActive::class,
            \App\Http\Middleware\SecurityHeadersMiddleware::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'subscription.active' => \App\Http\Middleware\EnsureSubscriptionAndProfileCompleted::class,
            'admin' => \App\Http\Middleware\EnsureUserIsAdministrator::class,
            'superadmin' => \App\Http\Middleware\EnsureUserIsSuperAdmin::class,
            'role' => \App\Http\Middleware\EnsureHasRole::class,
            'module' => \App\Http\Middleware\EnsureModuleAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (\Throwable $e, Request $request) {
            $renderUnavailable = static function (string $primaryService) use ($request) {
                if ($request->header('X-Inertia')) {
                    return \Inertia\Inertia::location(
                        route('system.service-unavailable', ['primary' => $primaryService])
                    );
                }

                $services = \App\Support\ServiceHealthDetector::detectAffectedServices($primaryService);

                if ($request->is('api/*') || $request->expectsJson()) {
                    return response()->json([
                        'message' => 'Layanan sedang mengalami gangguan sementara.',
                        'services' => $services,
                        'code' => 'SERVICE_UNAVAILABLE',
                    ], 503);
                }

                return response()->view('errors.env-not-ready', ['services' => $services], 503);
            };

            if ($e instanceof \Illuminate\Encryption\MissingAppKeyException) {
                return $renderUnavailable('Keamanan Aplikasi');
            }

            if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
                $rawMsg = strtolower($e->getMessage());
                $dbHost = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.host', ''));
                $dbName = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.database', ''));
                $dbUser = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.username', ''));

                $isConnectionOrConfigError = ($dbHost === '' || $dbName === '' || $dbUser === '')
                    || str_contains($rawMsg, 'could not translate host name')
                    || str_contains($rawMsg, 'name or service not known')
                    || str_contains($rawMsg, 'connection refused')
                    || str_contains($rawMsg, 'connection timed out')
                    || str_contains($rawMsg, 'could not connect to server')
                    || str_contains($rawMsg, 'server closed the connection unexpectedly')
                    || str_contains($rawMsg, 'ssl connection has been closed unexpectedly')
                    || str_contains($rawMsg, 'connection reset by peer')
                    || str_contains($rawMsg, 'the database system is starting up')
                    || str_contains($rawMsg, 'sqlstate[08006]')
                    || str_contains($rawMsg, 'sqlstate[08001]')
                    || str_contains($rawMsg, 'sqlstate[57p03]')
                    || str_contains($rawMsg, 'no such host')
                    || str_contains($rawMsg, 'password authentication failed')
                    || str_contains($rawMsg, 'access denied')
                    || str_contains($rawMsg, 'sqlstate[28p01]')
                    || str_contains($rawMsg, 'undefined table')
                    || str_contains($rawMsg, 'base table or view not found')
                    || str_contains($rawMsg, 'sqlstate[42p01]')
                    || str_contains($rawMsg, 'sqlstate[42s02]');

                if ($isConnectionOrConfigError) {
                    return $renderUnavailable('Layanan Database');
                }
            }

            if (
                $e instanceof \Aws\S3\Exception\S3Exception
                || $e instanceof \League\Flysystem\FilesystemException
            ) {
                return $renderUnavailable('Layanan Cloud Storage');
            }

            if ($e instanceof \Symfony\Component\Mailer\Exception\TransportExceptionInterface) {
                return $renderUnavailable('Layanan Email');
            }

            return null;
        });
    })->create();
