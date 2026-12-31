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
            if ($e instanceof \Illuminate\Encryption\MissingAppKeyException) {
                $payload = [
                    'badge' => 'Konfigurasi .env Belum Lengkap',
                    'title' => 'Kunci Enkripsi (APP_KEY) Belum Diatur',
                    'message' => 'Aplikasi belum dapat dijalankan karena variabel APP_KEY pada berkas .env masih kosong atau belum dibuat.',
                    'hint' => 'Buka terminal di folder proyek lalu jalankan: php artisan key:generate',
                ];
                return ($request->is('api/*') || $request->expectsJson())
                    ? response()->json(['message' => $payload['message'], 'code' => 'ENV_APP_KEY_MISSING'], 503)
                    : response()->view('errors.env-not-ready', $payload, 503);
            }

            if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
                $rawMsg = strtolower($e->getMessage());
                $dbHost = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.host', ''));
                $dbName = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.database', ''));
                $dbUser = trim((string) config('database.connections.' . config('database.default', 'pgsql') . '.username', ''));

                $isConnectionOrConfigError = false;
                $title = 'Koneksi Database Belum Tersedia';
                $message = 'Aplikasi belum dapat terhubung ke server database sesuai konfigurasi pada berkas .env.';
                $hint = 'Periksa kembali pengaturan DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, dan DB_PASSWORD pada berkas .env.';

                if ($dbHost === '' || $dbName === '' || $dbUser === '') {
                    $isConnectionOrConfigError = true;
                    $title = 'Konfigurasi Database (.env) Masih Kosong';
                    $message = 'Variabel koneksi database (DB_HOST, DB_DATABASE, atau DB_USERNAME) pada berkas .env belum diisi.';
                    $hint = 'Lengkapi variabel database pada berkas .env lalu muat ulang halaman ini.';
                } elseif (
                    str_contains($rawMsg, 'could not translate host name') ||
                    str_contains($rawMsg, 'name or service not known') ||
                    str_contains($rawMsg, 'connection refused') ||
                    str_contains($rawMsg, 'connection timed out') ||
                    str_contains($rawMsg, 'sqlstate[08006]') ||
                    str_contains($rawMsg, 'no such host')
                ) {
                    $isConnectionOrConfigError = true;
                    $title = 'Server Database Tidak Dapat Dijangkau';
                    $message = 'Aplikasi gagal menghubungi server database. Pastikan alamat DB_HOST, DB_PORT, dan koneksi jaringan dalam kondisi aktif.';
                } elseif (
                    str_contains($rawMsg, 'password authentication failed') ||
                    str_contains($rawMsg, 'access denied') ||
                    str_contains($rawMsg, 'sqlstate[28p01]')
                ) {
                    $isConnectionOrConfigError = true;
                    $title = 'Autentikasi Database Ditolak';
                    $message = 'Username atau kata sandi database pada berkas .env tidak sesuai.';
                } elseif (
                    str_contains($rawMsg, 'undefined table') ||
                    str_contains($rawMsg, 'base table or view not found') ||
                    str_contains($rawMsg, 'sqlstate[42p01]') ||
                    str_contains($rawMsg, 'sqlstate[42s02]')
                ) {
                    $isConnectionOrConfigError = true;
                    $title = 'Tabel Database Belum Dimigrasi';
                    $message = 'Koneksi ke database berhasil, tetapi struktur tabel aplikasi belum tersedia.';
                    $hint = 'Jalankan perintah php artisan migrate pada terminal server.';
                }

                if ($isConnectionOrConfigError) {
                    $payload = [
                        'badge' => 'Status Koneksi & .env',
                        'title' => $title,
                        'message' => $message,
                        'hint' => $hint,
                    ];
                    return ($request->is('api/*') || $request->expectsJson())
                        ? response()->json(['message' => $message, 'code' => 'ENV_DB_NOT_READY'], 503)
                        : response()->view('errors.env-not-ready', $payload, 503);
                }
            }

            return null;
        });
    })->create();
