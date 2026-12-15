<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Services\ActivityLogService;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function __construct(
        public TwoFactorService $twoFactor,
        public ActivityLogService $activityLog,
        public AccountLifecycleService $accountLifecycle,
    ) {}

    /**
     * Tampilkan halaman tantangan 2FA (OTP Email untuk pelanggan atau TOTP/Recovery Code untuk staf).
     */
    public function showChallenge(Request $request): View|RedirectResponse
    {
        $mode = (string) $request->session()->get('two_factor.mode', '');

        if ($mode === 'totp_setup') {
            return redirect()->route('two-factor.setup');
        }

        if (! in_array($mode, ['email_otp', 'totp_challenge'], true)) {
            $request->session()->forget('two_factor');

            return redirect()->route('login')
                ->with('error', 'Sesi verifikasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $user = $this->resolvePendingUser($request, $mode);

        if (! $user) {
            return redirect()->route('login')
                ->with('error', 'Sesi verifikasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $cooldownSeconds = $mode === 'email_otp'
            ? RateLimiter::availableIn('2fa-otp-resend|'.$user->id)
            : 0;

        $demoCodePreview = null;

        if ($this->twoFactor->shouldShowDemoCodePreview($user)) {
            if ($mode === 'email_otp') {
                $sessionDemoOtp = $request->session()->get('two_factor.demo_otp_preview');
                $demoCodePreview = is_string($sessionDemoOtp) && $sessionDemoOtp !== '' ? $sessionDemoOtp : null;
            } elseif ($mode === 'totp_challenge' && $user->hasConfirmedTotp()) {
                $demoCodePreview = $this->twoFactor->getCurrentTotpCode((string) $user->two_factor_secret);
            }
        }

        $devOtpPreview = $demoCodePreview === null && $mode === 'email_otp' && $this->twoFactor->shouldShowDevOtpBanner()
            ? $request->session()->get('two_factor.dev_otp_preview')
            : null;

        return view('auth.two-factor-challenge', [
            'mode' => $mode,
            'maskedEmail' => $this->twoFactor->maskEmail($user->email),
            'cooldownSeconds' => $cooldownSeconds,
            'devOtpPreview' => is_string($devOtpPreview) ? $devOtpPreview : null,
            'demoCodePreview' => $demoCodePreview,
            'trustedDeviceHours' => $this->twoFactor->trustedDeviceHoursFor($user),
        ]);
    }

    /**
     * Verifikasi tantangan 2FA (OTP Email atau TOTP/Recovery Code) sebelum membuat sesi login penuh.
     */
    public function verifyChallenge(Request $request): RedirectResponse
    {
        $mode = (string) $request->session()->get('two_factor.mode', '');

        if (! in_array($mode, ['email_otp', 'totp_challenge'], true)) {
            $request->session()->forget('two_factor');

            return redirect()->route('login')
                ->with('error', 'Sesi verifikasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $user = $this->resolvePendingUser($request, $mode);

        if (! $user) {
            return redirect()->route('login')
                ->with('error', 'Sesi verifikasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $remember = (bool) $request->session()->get('two_factor.remember', false);

        if ($mode === 'email_otp') {
            $validated = $request->validate([
                'code' => ['required', 'string', 'max:20'],
            ], [
                'code.required' => 'Kode OTP wajib diisi.',
            ]);

            $result = $this->twoFactor->verifyEmailOtp($user, (string) $validated['code']);

            if ($result['ok']) {
                return $this->completeAuthenticatedLogin($request, $user, $remember);
            }

            $this->activityLog->log(
                'users',
                'LOGIN_FAILED',
                "Gagal verifikasi OTP Email 2FA ({$result['reason']}) untuk {$user->email}.",
                $user->id,
                $request->ip()
            );

            $errorMessage = match ($result['reason']) {
                'expired' => 'Kode OTP sudah kedaluwarsa (melebihi 5 menit). Silakan kirim ulang kode baru.',
                'exhausted' => 'Kode OTP hangus karena sudah 5 kali salah coba. Silakan kirim ulang kode baru.',
                'missing' => 'Tidak ada kode OTP aktif. Silakan klik Kirim Ulang Kode OTP.',
                default => "Kode OTP tidak cocok. Sisa kesempatan percobaan: {$result['remaining_attempts']} kali.",
            };

            return back()->withErrors(['code' => $errorMessage]);
        }

        $useRecovery = $request->boolean('use_recovery');

        if ($useRecovery) {
            $validated = $request->validate([
                'recovery_code' => ['required', 'string', 'max:32'],
            ], [
                'recovery_code.required' => 'Kode pemulihan wajib diisi.',
            ]);

            if ($this->twoFactor->consumeRecoveryCode($user, (string) $validated['recovery_code'])) {
                return $this->completeAuthenticatedLogin($request, $user, $remember, null, false);
            }

            $this->activityLog->log(
                'users',
                'LOGIN_FAILED',
                "Gagal verifikasi 2FA Recovery Code untuk {$user->email}.",
                $user->id,
                $request->ip()
            );

            return back()
                ->withInput(['use_recovery' => '1'])
                ->withErrors(['recovery_code' => 'Kode pemulihan tidak valid atau sudah pernah digunakan.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Kode 6 digit Authenticator wajib diisi.',
        ]);

        if ($this->twoFactor->verifyTotpLogin($user, (string) $validated['code'])) {
            return $this->completeAuthenticatedLogin($request, $user, $remember);
        }

        $this->activityLog->log(
            'users',
            'LOGIN_FAILED',
            "Gagal verifikasi 2FA TOTP untuk {$user->email}.",
            $user->id,
            $request->ip()
        );

        return back()->withErrors([
            'code' => 'Kode Authenticator tidak cocok atau sudah pernah dipakai. Masukkan 6 digit terbaru dari aplikasi Authenticator Anda.',
        ]);
    }

    /**
     * Kirim ulang OTP Email 6 digit dengan batas cooldown 60 detik.
     */
    public function resendEmailOtp(Request $request): RedirectResponse
    {
        $user = $this->resolvePendingUser($request, 'email_otp');

        if (! $user) {
            return redirect()->route('login')
                ->with('error', 'Sesi verifikasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $key = '2fa-otp-resend|'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->with('error', "Mohon tunggu {$seconds} detik sebelum mengirim ulang kode OTP.");
        }

        RateLimiter::hit($key, TwoFactorService::EMAIL_OTP_RESEND_SECONDS);
        $isDemoPreview = $this->twoFactor->shouldShowDemoCodePreview($user);
        $plainOtp = $this->twoFactor->issueEmailOtp($user, $this->twoFactor->shouldSkipDemoEmailDelivery($user));

        $request->session()->put(
            'two_factor.expires_at',
            now()->addMinutes(TwoFactorService::CHALLENGE_SESSION_TTL_MINUTES)->timestamp
        );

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

        return back()->with('status', 'Kode OTP baru telah dikirim ke email Anda. Kode sebelumnya tidak lagi berlaku.');
    }

    /**
     * Tampilkan halaman wajib onboarding TOTP Authenticator (QR SVG lokal + setup key manual) untuk staf baru.
     */
    public function showSetup(Request $request): View|RedirectResponse
    {
        $user = $this->resolvePendingUser($request, 'totp_setup');

        if (! $user) {
            return redirect()->route('login')
                ->with('error', 'Sesi aktivasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $secret = $request->session()->get('two_factor.setup_secret');

        if (! is_string($secret) || $secret === '') {
            $secret = $this->twoFactor->generateTotpSecret();
            $request->session()->put('two_factor.setup_secret', $secret);
        }

        $otpAuthUrl = $this->twoFactor->buildOtpAuthUrl($user, $secret);

        return view('auth.two-factor-setup', [
            'user' => $user,
            'secret' => $secret,
            'qrCodeSvg' => $this->twoFactor->renderQrCodeSvg($otpAuthUrl),
        ]);
    }

    /**
     * Konfirmasi aktivasi TOTP pertama kali dengan 1 kode 6 digit valid lalu tampilkan 8 recovery codes sekali lihat.
     */
    public function confirmSetup(Request $request): RedirectResponse
    {
        $user = $this->resolvePendingUser($request, 'totp_setup');
        $secret = $request->session()->get('two_factor.setup_secret');

        if (! $user || ! is_string($secret) || $secret === '') {
            $request->session()->forget('two_factor');

            return redirect()->route('login')
                ->with('error', 'Sesi aktivasi 2FA telah berakhir. Silakan masuk kembali.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ], [
            'code.required' => 'Kode 6 digit dari aplikasi Authenticator wajib diisi.',
        ]);

        $plainRecoveryCodes = $this->twoFactor->confirmTotpSetup($user, $secret, (string) $validated['code'], $user->id);

        if ($plainRecoveryCodes === null) {
            $this->activityLog->log(
                'users',
                'LOGIN_FAILED',
                "Gagal konfirmasi setup 2FA TOTP untuk {$user->email}.",
                $user->id,
                $request->ip()
            );

            return back()->withErrors([
                'code' => 'Kode Authenticator tidak cocok. Pastikan jam di perangkat Anda sinkron dan masukkan 6 digit terbaru.',
            ]);
        }

        $remember = (bool) $request->session()->get('two_factor.remember', false);
        $request->session()->put('two_factor_fresh_recovery_codes', $plainRecoveryCodes);

        return $this->completeAuthenticatedLogin($request, $user, $remember, route('two-factor.recovery-codes'));
    }

    /**
     * Tampilkan 8 kode pemulihan 2FA sekali lihat tepat setelah aktivasi TOTP staf selesai.
     */
    public function showRecoveryCodes(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $dashboardUrl = $this->defaultDestinationFor($user);
        $codes = $request->session()->pull('two_factor_fresh_recovery_codes');

        if (! is_array($codes) || $codes === []) {
            return redirect($dashboardUrl);
        }

        return view('auth.two-factor-recovery-codes', [
            'recoveryCodes' => $codes,
            'dashboardUrl' => $dashboardUrl,
        ]);
    }

    /**
     * Batalkan proses 2FA pra-sesi dan kembalikan ke halaman login.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('two_factor');

        return redirect()->route('login');
    }

    /**
     * Ambil pengguna pra-sesi yang sedang menjalani tantangan 2FA bila state masih valid dan belum kedaluwarsa.
     */
    private function resolvePendingUser(Request $request, ?string $expectedMode = null): ?User
    {
        $userId = $request->session()->get('two_factor.user_id');
        $expiresAt = $request->session()->get('two_factor.expires_at');
        $mode = $request->session()->get('two_factor.mode');

        if (! is_numeric($userId) || ! is_numeric($expiresAt) || now()->timestamp > (int) $expiresAt) {
            $request->session()->forget('two_factor');

            return null;
        }

        if ($expectedMode !== null && $mode !== $expectedMode) {
            return null;
        }

        $user = User::find((int) $userId);

        if (! $user || $user->isDeactivated()) {
            $request->session()->forget('two_factor');

            return null;
        }

        return $user;
    }

    /**
     * Selesaikan autentikasi penuh setelah 2FA lolos, regenerasi session ID, dan arahkan ke halaman tujuan.
     */
    private function completeAuthenticatedLogin(
        Request $request,
        User $user,
        bool $remember,
        ?string $overrideRedirect = null,
        bool $trustDevice = true
    ): RedirectResponse {
        $request->session()->forget('two_factor');

        Auth::login($user, $remember);

        // Cegah Session Fixation dengan meregenerasi ID sesi baru
        $request->session()->regenerate();

        $this->accountLifecycle->touchActivity($user, force: true);

        if ($trustDevice) {
            $this->twoFactor->trustCurrentDevice($user, $request);
        }

        if ($overrideRedirect !== null) {
            return redirect($overrideRedirect)
                ->with('success', '2FA Authenticator berhasil diaktifkan! Simpan 8 kode pemulihan Anda sekarang.');
        }

        return redirect()->intended($this->defaultDestinationFor($user))
            ->with('success', 'Selamat datang kembali, '.$user->name.'!');
    }

    /**
     * Tentukan URL tujuan default setelah login sesuai peran pengguna.
     */
    private function defaultDestinationFor(User $user): string
    {
        return match ($user->role) {
            'admin' => Route::has('admin.dashboard') ? route('admin.dashboard') : route('home'),
            'kasir' => Route::has('kasir.dashboard') ? route('kasir.dashboard') : route('home'),
            default => route('home'),
        };
    }
}
