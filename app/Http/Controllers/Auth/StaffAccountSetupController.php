<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class StaffAccountSetupController extends Controller
{
    /**
     * Halaman pembuatan kata sandi pertama kali dari tautan email aktivasi petugas.
     * Sengaja dapat diakses baik saat guest maupun saat ada sesi lain yang sedang login.
     */
    public function show(Request $request, User $user): Response
    {
        $token = (string) $request->query('token', '');
        $hasValidSignature = $request->hasValidSignature();
        $isValidToken = $this->hasMatchingSetupToken($user, $token);
        $isNotExpired = $this->isSetupTokenNotExpired($user);

        $isValid = $hasValidSignature && $isValidToken && $isNotExpired && (bool) $user->pending_password_setup && $user->isActiveAccount();

        $invalidMessage = null;
        if (! $isValid) {
            if ($hasValidSignature && $isValidToken && (bool) $user->pending_password_setup && ! $isNotExpired) {
                $invalidMessage = 'Tautan pembuatan kata sandi sudah kedaluwarsa. Silakan minta Admin SPPG atau Superadmin untuk membuat ulang tautan verifikasi.';
            } else {
                $invalidMessage = 'Tautan pembuatan kata sandi tidak valid, sudah kedaluwarsa, atau sudah digunakan.';
            }
        }

        $unitNama = $isValid ? ($user->unitSppg?->nama ?? 'Unit SPPG') : null;
        $activeAuth = Auth::user();

        return Inertia::render('Auth/StaffSetupPassword', [
            'isValid' => $isValid,
            'invalidMessage' => $invalidMessage,
            'userId' => $isValid ? $user->id : null,
            'token' => $isValid ? $token : '',
            'account' => $isValid ? [
                'nama' => $user->nama,
                'email' => $user->email,
                'jabatan' => $user->jabatan ?: 'Staf SPPG',
                'role' => $user->role ?: 'Staf',
                'unit_nama' => $unitNama,
            ] : null,
            'differentActiveSessionEmail' => ($isValid && $activeAuth && (int) $activeAuth->id !== (int) $user->id)
                ? $activeAuth->email
                : null,
        ]);
    }

    /**
     * Simpan kata sandi baru petugas dan langsung login ke sistem SIPEGE.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        if (
            ! $user->isActiveAccount()
            || ! $user->pending_password_setup
            || ! $this->hasMatchingSetupToken($user, $validated['token'])
            || ! $this->isSetupTokenNotExpired($user)
        ) {
            return back()->withErrors([
                'token' => 'Tautan pembuatan kata sandi sudah kedaluwarsa, tidak valid, atau akun sedang dinonaktifkan.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_setup_token' => null,
            'pending_password_setup' => false,
            'password_setup_expires_at' => null,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'remember_token' => Str::random(60),
        ])->save();

        HandleInertiaRequests::forgetUserJabatanCache($user->id);

        if (Auth::check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('dashboard')
            ->with('success', "Kata sandi berhasil dibuat. Selamat datang di SIPEGE, {$user->nama}!");
    }

    private function hasMatchingSetupToken(User $user, string $plainToken): bool
    {
        if ($plainToken === '' || empty($user->password_setup_token)) {
            return false;
        }

        return hash_equals((string) $user->password_setup_token, hash('sha256', $plainToken));
    }

    private function isSetupTokenNotExpired(User $user): bool
    {
        if (! $user->password_setup_expires_at) {
            return false;
        }

        return now()->lte($user->password_setup_expires_at);
    }
}
