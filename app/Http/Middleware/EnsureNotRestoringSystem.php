<?php

namespace App\Http\Middleware;

use App\Services\BackupService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotRestoringSystem
{
    /**
     * Saat proses pemulihan (restore) sedang berjalan, tampilkan halaman pemeliharaan
     * untuk semua pengguna selain Superadmin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lock = BackupService::getActiveRestoreLock();
        if ($lock === null) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->isSuperAdmin()) {
            return $next($request);
        }

        // Izinkan endpoint pemeliharaan, login (untuk Superadmin), logout, dan health check
        if ($request->routeIs(
            'system.maintenance',
            'login',
            'logout',
            'impersonate.leave'
        ) || $request->is('up')) {
            return $next($request);
        }

        $message = (string) ($lock['message'] ?? 'Sistem sedang dalam pemeliharaan & pemulihan data oleh Administrator. Silakan coba beberapa saat lagi.');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'system_maintenance' => true,
                'message' => $message,
            ], 503);
        }

        return redirect()->route('system.maintenance');
    }
}
