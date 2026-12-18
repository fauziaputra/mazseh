<?php

namespace App\Providers;

use App\Models\DocumentPelanggan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Seluruh antarmuka berbahasa Indonesia: nama hari & bulan pada tanggal ikut Bahasa Indonesia
        Carbon::setLocale('id');

        // Lapis kedua login: batasi maksimal 20 percobaan per menit per IP
        // (lebih tinggi dari batas 5x per email+IP di LoginRequest agar pesan validasi lokal tetap muncul lebih dulu)
        RateLimiter::for('login-ip', function (Request $request): Limit {
            return Limit::perMinute(20)->by((string) $request->ip());
        });

        // Batasi pendaftaran akun baru maksimal 5 kali per menit per IP
        RateLimiter::for('register', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        // Batasi permintaan tautan reset kata sandi maksimal 5 kali per menit per IP
        RateLimiter::for('forgot-password', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        // Batasi pengiriman pesan AI Chatbot maksimal 15 kali per menit per IP
        RateLimiter::for('ai-chat', function (Request $request): Limit {
            return Limit::perMinute(15)->by((string) $request->ip());
        });

        // Batasi pengiriman ulang email aktivasi akun nonaktif maksimal 1 kali per menit per user/IP
        RateLimiter::for('reactivation-email', function (Request $request): Limit {
            $pendingId = (string) $request->session()->get('pending_reactivation_user_id', 'guest');

            return Limit::perMinute(1)->by('reactivation|'.$pendingId.'|'.$request->ip());
        });

        // Batasi percobaan verifikasi kode 2FA (TOTP / OTP Email) maksimal 10 kali per menit per user/IP
        RateLimiter::for('two-factor-verify', function (Request $request): Limit {
            $pendingId = (string) $request->session()->get('two_factor.user_id', 'guest');

            return Limit::perMinute(10)->by('2fa-verify|'.$pendingId.'|'.$request->ip());
        });

        // Batasi permintaan kirim ulang OTP Email 2FA maksimal 1 kali per menit per user/IP
        RateLimiter::for('two-factor-resend', function (Request $request): Limit {
            $pendingId = (string) $request->session()->get('two_factor.user_id', 'guest');

            return Limit::perMinute(1)->by('2fa-resend|'.$pendingId.'|'.$request->ip());
        });

        // Batasi permintaan reverse geocoding GPS maksimal 20 kali per menit per pengguna/IP
        RateLimiter::for('reverse-geocode', function (Request $request): Limit {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });

        // Batasi pencarian pelanggan walk-in kasir maksimal 60 kali per menit per pengguna/IP
        RateLimiter::for('kasir-customer-search', function (Request $request): Limit {
            $key = $request->user()?->id ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(60)->by($key);
        });

        // Batasi pengiriman form kontak publik maksimal 5 kali per menit per IP
        RateLimiter::for('contact-form', function (Request $request): Limit {
            return Limit::perMinute(5)->by((string) $request->ip());
        });

        // Bagikan ringkasan notifikasi in-app & peringatan dokumen khusus pelanggan ke header dan layout
        View::composer(['components.header', 'components.layouts.app'], function (BladeView $view): void {
            /** @var User|null $user */
            $user = Auth::user();

            if (! $user || ! $user->isPelanggan()) {
                $view->with([
                    'customerDocumentAlert' => null,
                    'unreadNotificationCount' => 0,
                    'recentNotifications' => collect(),
                ]);

                return;
            }

            $request = request();

            if (! $request->attributes->has('mazseh_customer_notifications')) {
                /** @var DocumentPelanggan|null $doc */
                $doc = $user->dokumenPelanggan()->first();

                /** @var array{customerDocumentAlert: DocumentPelanggan|null, unreadNotificationCount: int, recentNotifications: Collection<int, mixed>} $payload */
                $payload = [
                    'customerDocumentAlert' => $doc && $doc->needsCustomerReupload() ? $doc : null,
                    'unreadNotificationCount' => $user->unreadNotifications()->count(),
                    'recentNotifications' => $user->notifications()->latest()->limit(6)->get(),
                ];

                $request->attributes->set('mazseh_customer_notifications', $payload);
            }

            /** @var array{customerDocumentAlert: DocumentPelanggan|null, unreadNotificationCount: int, recentNotifications: Collection<int, mixed>} $cached */
            $cached = $request->attributes->get('mazseh_customer_notifications');
            $view->with($cached);
        });
    }
}
