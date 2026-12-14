<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserActivity
{
    public function __construct(public AccountLifecycleService $accountLifecycle) {}

    /**
     * Lacak aktivitas terakhir pengguna (throttle 30 menit) dan logout paksa bila akun dinonaktifkan.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user) {
            if ($user->isDeactivated()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                $message = $user->isDeactivatedByAdmin()
                    ? 'Akun Anda telah dinonaktifkan oleh Administrator. Silakan hubungi tim MAZSEH.'
                    : 'Akun Anda sedang nonaktif karena tidak ada aktivitas selama 30 hari. Silakan masuk kembali untuk menerima tautan aktivasi.';

                return redirect()->route('login')->with('error', $message);
            }

            $this->accountLifecycle->touchActivity($user);
        }

        return $next($request);
    }
}
