<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\SchemaCache;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Pastikan akun pengguna yang sedang login berstatus aktif.
     * Sekaligus catat waktu aktivitas terakhir (last_seen_at) untuk pantauan online Superadmin.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            if (Cache::add("user_last_seen_touch_{$user->id}", true, 60)) {
                $now = now();
                Cache::put("user_last_seen_at_{$user->id}", $now->timestamp, $now->copy()->addDays(30));
                try {
                    if (SchemaCache::hasColumn('users', 'last_seen_at')) {
                        User::where('id', $user->id)->update(['last_seen_at' => $now]);
                    }
                } catch (\Throwable) {
                    // Jangan gagalkan request jika update last_seen_at gagal
                }
            }
        }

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
