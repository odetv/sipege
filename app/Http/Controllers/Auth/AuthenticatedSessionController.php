<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();
        if ($user && method_exists($user, 'hasTwoFactorEnabled') && $user->hasTwoFactorEnabled()) {
            $remember = $request->boolean('remember');
            $userId = $user->id;
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put([
                'two_factor.login.id' => $userId,
                'two_factor.login.remember' => $remember,
                'two_factor.login.expires_at' => time() + 600,
            ]);

            return redirect(route('two-factor.login', [], false));
        }

        $request->session()->regenerate();
        if ($user && !$user->isSuperAdmin()) {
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

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
