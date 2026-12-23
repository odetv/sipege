<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Pastikan akun pengguna yang sedang login berstatus aktif.
     * Jika akun dinonaktifkan, tampilkan peringatan pada setiap halaman/aksi akunnya.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || $user->isSuperAdmin() || $user->isActiveAccount()) {
            return $next($request);
        }

        if ($request->routeIs('logout', 'account.deactivated', 'impersonate.leave')) {
            return $next($request);
        }

        // Izinkan link formulir publik non-login tetap bekerja bila dibuka
        if ($request->routeIs(
            'keamanan.public-*',
            'penerimaan.public-*',
            'aset-digital.public-*',
            'aset-digital.global-logo-download'
        )) {
            return $next($request);
        }

        $reason = trim((string) ($user->alasan_nonaktif ?? ''));
        $message = $reason !== ''
            ? "Akun Anda dinonaktifkan oleh Administrator. Alasan: {$reason}"
            : 'Akun Anda telah dinonaktifkan oleh Administrator. Silakan hubungi pengelola sistem.';

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'account_deactivated' => true,
                'message' => $message,
            ], 403);
        }

        return redirect()->route('account.deactivated');
    }
}
