<?php

namespace App\Http\Middleware;

use App\Support\SystemMaintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotRestoringSystem
{
    /**
     * Saat proses pemulihan (restore) atau mode Perbaikan aktif, tampilkan halaman pemeliharaan
     * untuk semua pengguna selain Superadmin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $lock = SystemMaintenance::getActiveLock();
        if ($lock === null) {
            return $next($request);
        }

        $user = $request->user();
        if ($user && $user->isSuperAdmin()) {
            return $next($request);
        }

        // Izinkan hanya halaman pemeliharaan, cek status pemeliharaan, logout, keluar impersonate, dan health check
        if ($request->routeIs(
            'system.maintenance',
            'system.maintenance.status',
            'system.service-unavailable',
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
