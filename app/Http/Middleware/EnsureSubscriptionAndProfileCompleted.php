<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSubscriptionAndProfileCompleted
{
    /**
     * Handle an incoming request.
     * Memastikan pengguna telah menyelesaikan verifikasi paket langganan aplikasi
     * dan melengkapi data profil & unit SPPG sebelum dapat mengakses sistem operasional.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Belum login dibiarkan lewat ke middleware auth standar
        if (!$user) {
            return $next($request);
        }

        // Superadmin selalu diizinkan akses penuh tanpa batas
        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        // Pengecualian rute dasar otentikasi agar tidak terjadi redirect loop
        if ($request->routeIs(
            'logout',
            'impersonate.leave',
            'verification.*',
            'password.*',
            'api.wilayah.*',
            'account.deactivated',
            'subscription.expired'
        )) {
            return $next($request);
        }

        // 1. Cek verifikasi email pengguna
        if (!$user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        // Pengecualian rute paket langganan setelah email terverifikasi
        if ($request->routeIs('paket-langganan.*', 'pembayaran.*')) {
            return $next($request);
        }

        // 0. Akun dengan role Guest tidak boleh mengakses modul operasional maupun onboarding
        if ($user->isGuest()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Akun dengan role Guest tidak dapat mengakses fitur operasional.',
                ], 403);
            }

            return redirect()->route('paket-langganan.index')
                ->with('warning', 'Akun dengan role Guest tidak memiliki akses ke halaman maupun fitur operasional. Silakan aktifkan paket langganan terlebih dahulu atau hubungi Administrator.');
        }

        // Cek masa berlaku langganan terlebih dahulu (berlaku juga bagi tenant administrator)
        if ($user->isPaymentVerified() && !$user->isSubscriptionActive()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Masa aktif langganan SPPG Anda telah berakhir. Silakan lakukan perpanjangan langganan.',
                    'subscription_expired' => true,
                ], 403);
            }

            return redirect()->route('subscription.expired');
        }

        // Administrator tenant yang masih aktif langganannya harus tetap memiliki unit SPPG terhubung
        if ($user->role === 'administrator') {
            $hasUnit = !empty($user->unit_sppg_id) || $user->ownedUnitSppg()->exists();
            if ($hasUnit || $request->routeIs('onboarding.*')) {
                return $next($request);
            }

            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unit SPPG belum terhubung dengan akun Anda. Silakan selesaikan onboarding terlebih dahulu.',
                ], 403);
            }

            return redirect()->route('onboarding.index');
        }

        // 2. Cek status pembayaran paket langganan (Role Member)
        if (!$user->isPaymentVerified()) {
            return redirect()->route('paket-langganan.index');
        }

        // Pengecualian rute onboarding setelah pembayaran valid
        if ($request->routeIs('onboarding.*')) {
            return $next($request);
        }

        // 3. Cek kelengkapan data profil dan Unit SPPG (inisialisasi awal)
        // Pengguna diarahkan ke /onboarding untuk melengkapi data terlebih dahulu
        if (!$user->isProfileCompleted()) {
            return redirect()->route('onboarding.index');
        }

        // 4. Cek apakah masa aktif langganan masih berlaku (SaaS Subscription Expiry Guard)
        if (!$user->isSubscriptionActive()) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Masa aktif langganan SPPG Anda telah berakhir. Silakan lakukan perpanjangan langganan.',
                    'subscription_expired' => true,
                ], 403);
            }

            return redirect()->route('subscription.expired');
        }

        return $next($request);
    }
}

