<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorAuthenticationController extends Controller
{
    private const SESSION_SETUP_SECRET = 'two_factor.setup.secret';
    private const SESSION_LOGIN_ID = 'two_factor.login.id';
    private const SESSION_LOGIN_REMEMBER = 'two_factor.login.remember';
    private const SESSION_LOGIN_EXPIRES = 'two_factor.login.expires_at';

    /**
     * Siapkan secret TOTP baru di session sebelum dikonfirmasi oleh pengguna.
     */
    public function prepare(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai dengan akun Anda.',
        ]);

        $user = $request->user();
        $secret = TotpService::generateSecret();

        $request->session()->put(self::SESSION_SETUP_SECRET, Crypt::encryptString($secret));

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => TotpService::getProvisioningUri($user->email, $secret),
        ]);
    }

    /**
     * Konfirmasi kode OTP dan aktifkan 2FA pada akun pengguna.
     */
    public function enable(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'code' => ['required', 'string', 'max:20'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai dengan akun Anda.',
            'code.required' => 'Kode autentikasi 6 digit wajib diisi.',
        ]);

        $encryptedPending = $request->session()->get(self::SESSION_SETUP_SECRET);
        if (!is_string($encryptedPending) || $encryptedPending === '') {
            throw ValidationException::withMessages([
                'code' => 'Sesi pengaturan 2FA belum dimulai atau sudah kedaluwarsa. Muat ulang kunci baru.',
            ]);
        }

        try {
            $secret = Crypt::decryptString($encryptedPending);
        } catch (\Throwable) {
            $request->session()->forget(self::SESSION_SETUP_SECRET);
            throw ValidationException::withMessages([
                'code' => 'Kunci pengaturan 2FA tidak valid. Silakan buat ulang kunci baru.',
            ]);
        }

        if (!TotpService::verifyCode($secret, $validated['code'])) {
            throw ValidationException::withMessages([
                'code' => 'Kode autentikasi 6 digit tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $recovery = TotpService::generateRecoveryCodes(8);

        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($recovery['hashed'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        $request->session()->forget(self::SESSION_SETUP_SECRET);

        return response()->json([
            'enabled' => true,
            'recovery_codes' => $recovery['plain'],
            'message' => 'Autentikasi dua faktor (2FA) berhasil diaktifkan.',
        ]);
    }

    /**
     * Buat ulang kode pemulihan 2FA (menonaktifkan kode lama).
     */
    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai dengan akun Anda.',
        ]);

        $user = $request->user();
        if (!$user->hasTwoFactorEnabled()) {
            return response()->json(['message' => '2FA belum diaktifkan pada akun ini.'], 422);
        }

        $recovery = TotpService::generateRecoveryCodes(8);
        $user->forceFill([
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode($recovery['hashed'])),
        ])->save();

        return response()->json([
            'recovery_codes' => $recovery['plain'],
            'message' => 'Kode pemulihan baru berhasil dibuat.',
        ]);
    }

    /**
     * Nonaktifkan 2FA dengan verifikasi kata sandi saat ini.
     */
    public function disable(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai dengan akun Anda.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $request->session()->forget(self::SESSION_SETUP_SECRET);

        return response()->json([
            'enabled' => false,
            'message' => 'Autentikasi dua faktor (2FA) telah dinonaktifkan.',
        ]);
    }

    /**
     * Tampilkan halaman tantangan 2FA setelah verifikasi sandi pada proses login.
     */
    public function createChallenge(Request $request): Response|RedirectResponse
    {
        if (!$this->hasPendingLoginChallenge($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    /**
     * Verifikasi kode OTP atau recovery code saat login 2FA.
     */
    public function verifyChallenge(Request $request): RedirectResponse
    {
        if (!$this->hasPendingLoginChallenge($request)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi dua faktor sudah berakhir. Silakan masuk kembali.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);

        $user = User::find((int) $request->session()->get(self::SESSION_LOGIN_ID));
        if (!$user || !$user->hasTwoFactorEnabled()) {
            $this->clearPendingChallenge($request);
            return redirect()->route('login')->withErrors([
                'email' => 'Sesi verifikasi dua faktor tidak valid.',
            ]);
        }

        $verified = false;
        $codeInput = trim((string) ($validated['code'] ?? ''));
        $recoveryInput = trim((string) ($validated['recovery_code'] ?? ''));

        if ($codeInput !== '') {
            $verified = TotpService::verifyCode((string) $user->two_factor_secret, $codeInput);
            if (!$verified) {
                throw ValidationException::withMessages([
                    'code' => 'Kode autentikasi 6 digit tidak valid.',
                ]);
            }
        } elseif ($recoveryInput !== '') {
            $storedHashed = [];
            if (!empty($user->two_factor_recovery_codes)) {
                try {
                    $decoded = json_decode(Crypt::decryptString((string) $user->two_factor_recovery_codes), true);
                    $storedHashed = is_array($decoded) ? $decoded : [];
                } catch (\Throwable) {
                    $storedHashed = [];
                }
            }

            $remaining = TotpService::consumeRecoveryCode($storedHashed, $recoveryInput);
            if ($remaining === null) {
                throw ValidationException::withMessages([
                    'recovery_code' => 'Kode pemulihan tidak valid atau sudah pernah digunakan.',
                ]);
            }

            $user->forceFill([
                'two_factor_recovery_codes' => Crypt::encryptString(json_encode($remaining)),
            ])->save();
            $verified = true;
        } else {
            throw ValidationException::withMessages([
                'code' => 'Masukkan kode OTP 6 digit atau kode pemulihan.',
            ]);
        }

        if (!$verified) {
            return redirect()->route('login');
        }

        $remember = (bool) $request->session()->get(self::SESSION_LOGIN_REMEMBER, false);
        $this->clearPendingChallenge($request);

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        if (!$user->isSuperAdmin()) {
            if (!$user->isActiveAccount()) {
                return redirect()->route('account.deactivated');
            }
            if ($user->isGuest()) {
                return redirect()->route('paket-langganan.index');
            }
            if ($user->isPaymentVerified() && !$user->isSubscriptionActive()) {
                return redirect()->route('subscription.expired');
            }
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function hasPendingLoginChallenge(Request $request): bool
    {
        $userId = $request->session()->get(self::SESSION_LOGIN_ID);
        $expiresAt = (int) $request->session()->get(self::SESSION_LOGIN_EXPIRES, 0);

        if (!$userId || $expiresAt < time()) {
            $this->clearPendingChallenge($request);
            return false;
        }

        return true;
    }

    private function clearPendingChallenge(Request $request): void
    {
        $request->session()->forget([
            self::SESSION_LOGIN_ID,
            self::SESSION_LOGIN_REMEMBER,
            self::SESSION_LOGIN_EXPIRES,
        ]);
    }
}
