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

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        $resolvedAction = $action ?: self::inferActionFromHttpMethod($request);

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
