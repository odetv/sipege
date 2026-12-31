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
            $detectAffectedServices = static function (string $primaryService): array {
                $services = [$primaryService];

                $r2Key = trim((string) (config('filesystems.disks.r2.key') ?: env('R2_ACCESS_KEY_ID', '')));
                $r2Secret = trim((string) (config('filesystems.disks.r2.secret') ?: env('R2_SECRET_ACCESS_KEY', '')));
                $r2Bucket = trim((string) (config('filesystems.disks.r2.bucket') ?: env('R2_BUCKET', '')));
                $r2Endpoint = trim((string) (config('filesystems.disks.r2.endpoint') ?: env('R2_ENDPOINT', '') ?: env('R2_ACCOUNT_ID', '')));
                if ($r2Key === '' || $r2Secret === '' || $r2Bucket === '' || $r2Endpoint === '') {
                    $services[] = 'Layanan Cloud Storage';
                }

                $mailHost = trim((string) (config('mail.mailers.smtp.host') ?: env('MAIL_HOST', '')));
                if ($mailHost === '' || $mailHost === '127.0.0.1') {
                    $services[] = 'Layanan Email';
                }

                $fsId = trim((string) (config('services.fatsecret.client_id') ?: env('FATSECRET_CLIENT_ID', '')));
                $fsSecret = trim((string) (config('services.fatsecret.client_secret') ?: env('FATSECRET_CLIENT_SECRET', '')));
                if ($fsId === '' || $fsSecret === '') {
                    $services[] = 'Layanan FatSecret';
                }

                $geminiKey = trim((string) (config('services.gemini.api_key') ?: env('GEMINI_API_KEY', '')));
                $openaiKey = trim((string) env('OPENAI_API_KEY', ''));
                $aiKey = trim((string) env('AI_API_KEY', ''));
                if ($geminiKey === '' && $openaiKey === '' && $aiKey === '') {
                    $services[] = 'Layanan AI';
                }

                return array_values(array_unique($services));
            };

            if ($e instanceof \Illuminate\Encryption\MissingAppKeyException) {
                $services = $detectAffectedServices('Keamanan Aplikasi');
                return ($request->is('api/*') || $request->expectsJson())
                    ? response()->json(['message' => 'Layanan sedang mengalami gangguan sementara.', 'services' => $services, 'code' => 'SERVICE_UNAVAILABLE'], 503)
                    : response()->view('errors.env-not-ready', ['services' => $services], 503);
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
                    $services = $detectAffectedServices('Layanan Database');
                    return ($request->is('api/*') || $request->expectsJson())
                        ? response()->json(['message' => 'Layanan sedang mengalami gangguan sementara.', 'services' => $services, 'code' => 'SERVICE_UNAVAILABLE'], 503)
                        : response()->view('errors.env-not-ready', ['services' => $services], 503);
                }
            }

            return null;
        });
    })->create();
