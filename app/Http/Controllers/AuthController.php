<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(public AccountLifecycleService $accountLifecycle) {}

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

        // Cegah Session Fixation dengan meregenerasi ID sesi baru
        $request->session()->regenerate();

        $defaultDestination = match ($user->role) {
            'admin' => Route::has('admin.dashboard') ? route('admin.dashboard') : route('home'),
            'kasir' => Route::has('kasir.dashboard') ? route('kasir.dashboard') : route('home'),
            default => route('home'),
        };

        return redirect()->intended($defaultDestination)
            ->with('success', 'Selamat datang kembali, '.$user->name.'!');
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
