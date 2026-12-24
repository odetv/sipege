<?php

namespace App\Http\Middleware;

use App\Services\HakAksesService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    /**
     * Cek akses modul dan tindakan berdasarkan matriks Hak Akses dinamis.
     * Pemakaian di route: ->middleware('module:data_master') atau ->middleware('module:data_master,create_account')
     */
    public function handle(Request $request, Closure $next, string $module, ?string $action = null): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        $resolvedAction = $action ?: self::inferActionFromHttpMethod($request);

        if ($user->isSuperAdmin()) {
            $isAllowedPlatformRoute = ($module === 'dashboard' && $resolvedAction === 'view')
                || $request->routeIs('admin.*');

            if ($isAllowedPlatformRoute) {
                return $next($request);
            }

            return self::rejectSuperadminOperationalAccess($request, $module, $resolvedAction);
        }

        // Evaluasi akses modul + satu atau beberapa tindakan terpisah tanda '+'
        $hasModule = HakAksesService::can($user, $module, null);
        $hasAction = $hasModule;
        if ($hasAction && $resolvedAction !== null && $resolvedAction !== '') {
            foreach (explode('+', $resolvedAction) as $singleAction) {
                $singleAction = trim($singleAction);
                if ($singleAction !== '' && !HakAksesService::can($user, $module, $singleAction)) {
                    $hasAction = false;
                    break;
                }
            }
        }

        if ($hasModule && $hasAction) {
            return $next($request);
        }

        $message = 'Akses ditolak. Role, jabatan, atau paket langganan akun Anda tidak memiliki izin untuk fitur atau tindakan ini.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'module' => $module,
                'action' => $resolvedAction,
            ], 403);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->header('X-Inertia')) {
            return redirect()->route('dashboard')->with('error', $message);
        }

        abort(403, $message);
    }

    /**
     * Tolak akses langsung Superadmin ke rute/fitur operasional Unit SPPG yang berada di luar cakupan data platformnya.
     */
    public static function rejectSuperadminOperationalAccess(
        Request $request,
        ?string $module = null,
        ?string $action = null
    ): Response {
        $message = 'Akun Superadmin Platform hanya mengelola sistem dengan identitas Nama, Email, dan Kata Sandi serta tidak terikat pada data Unit SPPG. Jika ingin mencoba atau meninjau halaman fitur ini, silakan masuk ke akun pengguna melalui menu Kelola Pengguna.';
        $kelolaPenggunaUrl = route('admin.pengguna.index');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'superadmin_restricted' => true,
                'kelola_pengguna_url' => $kelolaPenggunaUrl,
                'module' => $module,
                'action' => $action,
            ], 403);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD') || $request->header('X-Inertia')) {
            return redirect()->route('dashboard')
                ->with('warning', $message)
                ->with('superadmin_access_warning', [
                    'title' => 'Akses Fitur Operasional Dibatasi',
                    'message' => $message,
                    'target_url' => $request->getRequestUri(),
                    'kelola_pengguna_url' => $kelolaPenggunaUrl,
                ]);
        }

        abort(403, $message);
    }

    private static function inferActionFromHttpMethod(Request $request): ?string
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return 'view';
        }
        if ($request->isMethod('DELETE')) {
            return 'delete';
        }
        if ($request->isMethod('PUT') || $request->isMethod('PATCH')) {
            return 'update';
        }
        if ($request->isMethod('POST')) {
            $path = strtolower($request->path());
            if (str_contains($path, 'bulk-destroy') || str_contains($path, 'bulk-delete') || str_contains($path, 'destroy-all')) {
                return 'delete';
            }
            if (str_contains($path, 'regenerate-token') || str_contains($path, 'regenerate-monitoring-token')) {
                return 'manage_token';
            }
            if (str_contains($path, 'import')) {
                return 'import';
            }
            if (str_contains($path, 'export') || str_contains($path, 'download') || str_contains($path, 'generate-')) {
                return 'export';
            }

            return 'create';
        }

        return null;
    }
}
