<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        public AccountLifecycleService $accountLifecycle,
        public TwoFactorService $twoFactor,
    ) {}

    /**
     * Tampilkan form login.
     */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /**
     * Proses autentikasi login pengguna.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        $user = $request->authenticate();

        if ($user->isDeactivatedForInactivity()) {
            $request->session()->put('pending_reactivation_user_id', $user->id);

            $key = 'reactivation-send|'.$user->id;
            if (! RateLimiter::tooManyAttempts($key, 1)) {
                RateLimiter::hit($key, 60);
                $this->accountLifecycle->sendReactivationLink($user);
            }

            return redirect()->route('account.inactive')
                ->with('status', 'Akun Anda dinonaktifkan karena tidak aktif lebih dari 30 hari. Tautan aktivasi telah dikirim ke email Anda.');
        }

        if ($user->usesTotpTwoFactor()) {
            $mode = $user->hasConfirmedTotp() ? 'totp_challenge' : 'totp_setup';
        } else {
            $mode = 'email_otp';
        }

        $request->session()->forget('two_factor');
        $request->session()->put('two_factor', [
            'user_id' => $user->id,
            'remember' => $request->boolean('remember'),
            'mode' => $mode,
            'expires_at' => now()->addMinutes(TwoFactorService::CHALLENGE_SESSION_TTL_MINUTES)->timestamp,
        ]);

        if ($mode === 'totp_setup') {
            $secret = $this->twoFactor->generateTotpSecret();
            $request->session()->put('two_factor.setup_secret', $secret);

            return redirect()->route('two-factor.setup');
        }

        if ($mode === 'totp_challenge') {
            return redirect()->route('two-factor.challenge');
        }

        $plainOtp = $this->twoFactor->issueEmailOtp($user);
        RateLimiter::hit('2fa-otp-resend|'.$user->id, TwoFactorService::EMAIL_OTP_RESEND_SECONDS);

        if ($this->twoFactor->shouldShowDevOtpBanner()) {
            $request->session()->put('two_factor.dev_otp_preview', $plainOtp);
        } else {
            $request->session()->forget('two_factor.dev_otp_preview');
        }

        return redirect()->route('two-factor.challenge')
            ->with('status', 'Kode verifikasi 6 digit (OTP) telah dikirim ke email terdaftar Anda.');
    }

    /**
     * Tampilkan form registrasi pengguna baru.
     */
    public function showRegister(): View
    {
        return view('auth.register');
    }

    /**
     * Proses registrasi pengguna baru.
     */
    public function register(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => Hash::make($validated['password']),
        ]);

        $user->forceFill([
            'last_activity_at' => now(),
        ])->save();

        return redirect()->route('login')
            ->with('success', 'Akun berhasil dibuat! Silakan masuk dengan email dan kata sandi Anda.');
    }

    /**
     * Tampilkan form lupa kata sandi.
     */
    public function showForgotPassword(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Simulasi kirim tautan reset kata sandi.
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        return back()->with('status', 'Tautan pemulihan kata sandi telah dikirim ke alamat email Anda (simulasi).');
    }

    /**
     * Proses keluar akun (logout) dengan Session Invalidation penuh.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        // Hapus seluruh data sesi dan batalkan masa berlaku session ID lama
        $request->session()->invalidate();

        // Buat ulang CSRF token baru agar token lama tidak bisa dipakai ulang
        $request->session()->regenerateToken();

        return redirect()->route('home')
            ->with('success', 'Anda telah berhasil keluar akun.');
    }
}
