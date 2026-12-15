<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Services\ActivityLogService;
use App\Services\TwoFactorService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        public AccountLifecycleService $accountLifecycle,
        public TwoFactorService $twoFactor,
        public ActivityLogService $activityLog,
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

        if ($this->twoFactor->shouldBypassTwoFactorForDemo($user) || $this->twoFactor->hasValidTrustedDevice($user, $request)) {
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();
            $this->accountLifecycle->touchActivity($user, force: true);

            $defaultDestination = match ($user->role) {
                'admin' => Route::has('admin.dashboard') ? route('admin.dashboard') : route('home'),
                'kasir' => Route::has('kasir.dashboard') ? route('kasir.dashboard') : route('home'),
                default => route('home'),
            };

            return redirect()->intended($defaultDestination)
                ->with('success', 'Selamat datang kembali, '.$user->name.'!');
        }

        $this->twoFactor->ensureDemoTotpReady($user);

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

        $isDemoPreview = $this->twoFactor->shouldShowDemoCodePreview($user);
        $plainOtp = $this->twoFactor->issueEmailOtp($user, $this->twoFactor->shouldSkipDemoEmailDelivery($user));
        RateLimiter::hit('2fa-otp-resend|'.$user->id, TwoFactorService::EMAIL_OTP_RESEND_SECONDS);

        if ($isDemoPreview) {
            $request->session()->put('two_factor.demo_otp_preview', $plainOtp);
        } else {
            $request->session()->forget('two_factor.demo_otp_preview');
        }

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
     * Kirim tautan pemulihan kata sandi via email (dengan proteksi enumerasi akun & guard nonaktif Admin).
     */
    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.max' => 'Alamat email maksimal 255 karakter.',
        ]);

        $email = Str::lower(trim((string) $validated['email']));
        $user = User::query()->where('email', $email)->first();

        if ($user && ! $user->isDeactivatedByAdmin()) {
            Password::sendResetLink(['email' => $email]);
        }

        return back()->with(
            'status',
            'Jika alamat email terdaftar, tautan pemulihan kata sandi telah dikirim ke kotak masuk Anda (berlaku 60 menit).'
        );
    }

    /**
     * Tampilkan form atur ulang kata sandi baru dari tautan email.
     */
    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Verifikasi token pemulihan, simpan kata sandi baru, hapus sesi lama, lalu arahkan ke halaman login (tetap wajib 2FA).
     */
    public function resetPassword(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ], [
            'token.required' => 'Token pemulihan tidak valid.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.max' => 'Kata sandi baru maksimal 255 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.min' => 'Kata sandi baru minimal terdiri dari 8 karakter.',
            'password.password.letters' => 'Kata sandi baru harus memuat minimal satu huruf.',
            'password.password.numbers' => 'Kata sandi baru harus memuat minimal satu angka.',
        ]);

        $targetUser = User::query()->where('email', $validated['email'])->first();

        if ($targetUser && $targetUser->isDeactivatedByAdmin()) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'Akun Anda dinonaktifkan oleh Administrator. Silakan hubungi tim MAZSEH untuk bantuan.']);
        }

        $status = Password::reset(
            [
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password) use ($request): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }

                $this->twoFactor->revokeTrustedDevices($user);

                RateLimiter::clear(Str::transliterate(Str::lower($user->email).'|'.$request->ip()));

                $this->activityLog->log(
                    'users',
                    'UPDATE',
                    "Mengatur ulang kata sandi melalui tautan pemulihan email ({$user->email}).",
                    $user->id,
                    $request->ip()
                );

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')
                ->with('success', 'Kata sandi Anda berhasil diperbarui! Silakan masuk dengan kata sandi baru Anda.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'Tautan pemulihan kata sandi tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.']);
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
