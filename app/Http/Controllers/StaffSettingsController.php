<?php

namespace App\Http\Controllers;

use App\Models\LogActivity;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\TwoFactorService;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class StaffSettingsController extends Controller
{
    public function __construct(
        public TwoFactorService $twoFactor,
        public ActivityLogService $activityLog,
    ) {}

    /**
     * Halaman pengaturan akun staf: profil, kata sandi, 2FA TOTP, sesi aktif, dan jejak aktivitas.
     */
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $pendingSecret = $request->session()->get('staff_totp_rotation_secret');
        $rotationSecret = is_string($pendingSecret) && $pendingSecret !== '' ? $pendingSecret : null;

        return view('staff.settings', [
            'user' => $user,
            'otherSessionCount' => $this->otherSessionsQuery($request)?->count(),
            'activities' => LogActivity::where('user_id', $user->id)->orderByDesc('id_log')->limit(10)->get(),
            'remainingRecoveryCodes' => $user->remainingRecoveryCodesCount(),
            'freshRecoveryCodes' => $request->session()->pull('staff_fresh_recovery_codes'),
            'rotationSecret' => $rotationSecret,
            'rotationQrSvg' => $rotationSecret !== null
                ? $this->twoFactor->renderQrCodeSvg($this->twoFactor->buildOtpAuthUrl($user, $rotationSecret))
                : null,
        ]);
    }

    /**
     * Perbarui nama, email, dan nomor telepon staf.
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user->update($validated);
        LogActivity::record('users', 'UPDATE', "Memperbarui profil akun sendiri ({$user->email}).");

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    /**
     * Ganti kata sandi: wajib kata sandi lama, lalu sesi lain otomatis dikeluarkan.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->mixedCase()->numbers()],
        ], [
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);

        $request->user()->update(['password' => Hash::make($validated['password'])]);
        $request->session()->regenerate();
        $this->otherSessionsQuery($request)?->delete();
        $this->twoFactor->revokeTrustedDevices($request->user());
        LogActivity::record('users', 'UPDATE', 'Mengganti kata sandi akun sendiri dan mengeluarkan sesi lain.');

        return back()->with('success', 'Kata sandi diganti. Sesi di perangkat lain telah dikeluarkan.');
    }

    /**
     * Keluarkan semua sesi akun ini di perangkat lain.
     */
    public function logoutOtherSessions(Request $request): RedirectResponse
    {
        $request->validateWithBag('sessions', [
            'current_password_sessions' => ['required', 'current_password'],
        ], [
            'current_password_sessions.current_password' => 'Kata sandi tidak sesuai.',
        ]);

        $removed = $this->otherSessionsQuery($request)?->delete() ?? 0;
        $this->twoFactor->revokeTrustedDevices(
            $request->user(),
            $this->twoFactor->currentTrustedDeviceSelector($request)
        );
        LogActivity::record('sessions', 'DELETE', "Mengeluarkan {$removed} sesi lain dari akun sendiri.");

        return back()->with('success', "{$removed} sesi di perangkat lain telah dikeluarkan.");
    }

    /**
     * Buat ulang 8 kode pemulihan 2FA baru (wajib konfirmasi kata sandi saat ini).
     */
    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $request->validateWithBag('twoFactorRecovery', [
            'current_password_recovery' => ['required', 'current_password'],
        ], [
            'current_password_recovery.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password_recovery.current_password' => 'Kata sandi saat ini tidak sesuai.',
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! $user->hasConfirmedTotp()) {
            return back()->with('error', '2FA TOTP belum aktif pada akun ini.');
        }

        $codes = $this->twoFactor->regenerateRecoveryCodes($user);
        $request->session()->put('staff_fresh_recovery_codes', $codes);

        return back()->with('success', '8 kode pemulihan baru telah dibuat. Simpan segera karena hanya ditampilkan satu kali.');
    }

    /**
     * Mulai proses pergantian perangkat Authenticator (wajib kata sandi saat ini + 1 kode TOTP aktif).
     */
    public function startTotpRotation(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('twoFactorRotate', [
            'current_password_rotate' => ['required', 'current_password'],
            'current_totp_code' => ['required', 'string', 'max:20'],
        ], [
            'current_password_rotate.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password_rotate.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'current_totp_code.required' => 'Kode 6 digit dari Authenticator aktif wajib diisi.',
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! $user->hasConfirmedTotp()) {
            return back()->with('error', '2FA TOTP belum aktif pada akun ini.');
        }

        if (! $this->twoFactor->verifyTotpLogin($user, (string) $validated['current_totp_code'])) {
            $this->activityLog->log(
                'users',
                'LOGIN_FAILED',
                "Gagal verifikasi kode TOTP saat memulai rotasi Authenticator untuk {$user->email}.",
                $user->id,
                $request->ip()
            );

            return back()->withErrors([
                'current_totp_code' => 'Kode Authenticator aktif tidak cocok atau sudah pernah digunakan.',
            ], 'twoFactorRotate');
        }

        $newSecret = $this->twoFactor->generateTotpSecret();
        $request->session()->put('staff_totp_rotation_secret', $newSecret);

        return back()->with('success', 'Pindai QR Code baru di bawah lalu masukkan 6 digit dari perangkat Authenticator baru Anda.');
    }

    /**
     * Selesaikan pergantian perangkat Authenticator, buat 8 kode pemulihan baru, dan keluarkan sesi lain.
     */
    public function confirmTotpRotation(Request $request): RedirectResponse
    {
        $newSecret = $request->session()->get('staff_totp_rotation_secret');

        if (! is_string($newSecret) || $newSecret === '') {
            return back()->with('error', 'Sesi pergantian perangkat Authenticator tidak ditemukan. Silakan mulai ulang.');
        }

        $validated = $request->validateWithBag('twoFactorRotate', [
            'new_totp_code' => ['required', 'string', 'max:20'],
        ], [
            'new_totp_code.required' => 'Kode 6 digit dari perangkat Authenticator baru wajib diisi.',
        ]);

        /** @var User $user */
        $user = $request->user();

        $plainCodes = $this->twoFactor->confirmTotpSetup($user, $newSecret, (string) $validated['new_totp_code'], $user->id);

        if ($plainCodes === null) {
            $this->activityLog->log(
                'users',
                'LOGIN_FAILED',
                "Gagal konfirmasi kode TOTP perangkat baru saat rotasi Authenticator untuk {$user->email}.",
                $user->id,
                $request->ip()
            );

            return back()->withErrors([
                'new_totp_code' => 'Kode 6 digit dari perangkat baru tidak cocok.',
            ], 'twoFactorRotate');
        }

        $request->session()->forget('staff_totp_rotation_secret');
        $this->otherSessionsQuery($request)?->delete();
        $this->twoFactor->revokeTrustedDevices($user);
        $request->session()->put('staff_fresh_recovery_codes', $plainCodes);

        return back()->with('success', 'Perangkat Authenticator berhasil diperbarui dan sesi lain telah dikeluarkan.');
    }

    /**
     * Query sesi lain milik pengguna (hanya tersedia bila sesi disimpan di database).
     */
    private function otherSessionsQuery(Request $request): ?Builder
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId());
    }
}
