<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AccountReactivationController extends Controller
{
    public function __construct(public AccountLifecycleService $accountLifecycle) {}

    /**
     * Tampilkan halaman pemberitahuan akun nonaktif beserta opsi kirim ulang tautan aktivasi.
     */
    public function showNotice(Request $request): View|RedirectResponse
    {
        $userId = $request->session()->get('pending_reactivation_user_id');
        $user = is_numeric($userId) ? User::find((int) $userId) : null;

        if (! $user || ! $user->isDeactivatedForInactivity()) {
            $request->session()->forget('pending_reactivation_user_id');

            return redirect()->route('login');
        }

        $cooldownSeconds = RateLimiter::availableIn('reactivation-send|'.$user->id);

        return view('auth.account-inactive', [
            'maskedEmail' => $this->accountLifecycle->maskEmail($user->email),
            'cooldownSeconds' => $cooldownSeconds,
        ]);
    }

    /**
     * Kirim ulang tautan aktivasi akun dengan batas 1 kali per 60 detik.
     */
    public function resend(Request $request): RedirectResponse
    {
        $userId = $request->session()->get('pending_reactivation_user_id');
        $user = is_numeric($userId) ? User::find((int) $userId) : null;

        if (! $user || ! $user->isDeactivatedForInactivity()) {
            $request->session()->forget('pending_reactivation_user_id');

            return redirect()->route('login')
                ->with('error', 'Sesi aktivasi akun tidak ditemukan. Silakan masuk kembali.');
        }

        $key = 'reactivation-send|'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->with('error', "Mohon tunggu {$seconds} detik sebelum mengirim ulang tautan aktivasi.");
        }

        RateLimiter::hit($key, 60);
        $this->accountLifecycle->sendReactivationLink($user);

        return back()->with('status', 'Tautan aktivasi baru telah dikirim ke email Anda. Tautan sebelumnya kini tidak berlaku.');
    }

    /**
     * Verifikasi Temporary Signed URL + nonce sekali pakai lalu aktifkan kembali akun tanpa auto-login.
     */
    public function verify(Request $request, int $user, string $nonce): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return redirect()->route('login')
                ->with('error', 'Tautan aktivasi tidak valid atau sudah kedaluwarsa. Silakan masuk kembali untuk menerima tautan baru.');
        }

        $account = User::find($user);

        if (! $account || ! $this->accountLifecycle->completeEmailReactivation($account, $nonce)) {
            return redirect()->route('login')
                ->with('error', 'Tautan aktivasi sudah pernah digunakan atau tidak berlaku.');
        }

        $request->session()->forget('pending_reactivation_user_id');

        return redirect()->route('login')
            ->with('success', 'Akun Anda berhasil diaktifkan kembali! Silakan masuk dengan email dan kata sandi Anda.');
    }
}
