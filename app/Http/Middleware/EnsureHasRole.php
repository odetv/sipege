<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHasRole
{
    /**
     * Pastikan pengguna memiliki salah satu role yang diizinkan pada modul tertentu.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return redirect()->route('login');
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        if (!in_array((string) $user->role, $roles, true)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak. Role Anda tidak diizinkan mengakses modul ini.'], 403);
            }

            return redirect()->route('dashboard')->with('error', 'Akses ditolak. Role akun Anda tidak memiliki izin untuk membuka modul tersebut.');
        }

        return $next($request);
    }
}
