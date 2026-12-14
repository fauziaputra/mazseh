<?php

namespace App\Models;

use App\Mail\ResetPasswordMail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;

#[Fillable(['name', 'email', 'password', 'phone', 'city', 'address', 'sim_number'])]
#[Hidden(['password', 'remember_token', 'reactivation_nonce', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_activity_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'inactivity_warning_sent_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_used_slice' => 'integer',
        ];
    }

    /**
     * Cek apakah pengguna memiliki salah satu peran yang diberikan.
     */
    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Cek apakah pengguna merupakan staf yang boleh membuka panel kasir.
     */
    public function canAccessKasirPanel(): bool
    {
        return $this->hasRole('kasir', 'admin');
    }

    /**
     * Cek apakah pengguna memiliki role admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Cek apakah pengguna memiliki role kasir.
     */
    public function isKasir(): bool
    {
        return $this->role === 'kasir';
    }

    /**
     * Cek apakah pengguna memiliki role pelanggan.
     */
    public function isPelanggan(): bool
    {
        return $this->role === 'pelanggan';
    }

    /**
     * Cek apakah akun pengguna sedang dalam status nonaktif.
     */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Cek apakah akun dinonaktifkan otomatis karena tidak aktif.
     */
    public function isDeactivatedForInactivity(): bool
    {
        return $this->isDeactivated() && $this->deactivation_reason === 'inactivity';
    }

    /**
     * Cek apakah akun dinonaktifkan secara manual oleh Admin.
     */
    public function isDeactivatedByAdmin(): bool
    {
        return $this->isDeactivated() && $this->deactivation_reason === 'admin';
    }

    /**
     * Cek apakah pengguna masih memiliki transaksi sewa yang aktif berjalan.
     */
    public function hasActiveTransactions(): bool
    {
        return $this->transaksi()
            ->whereIn('status_pesanan', Transaksi::ACTIVE_STATUSES)
            ->exists();
    }

    /**
     * Cek apakah pengguna wajib menggunakan 2FA TOTP Authenticator (Admin & Kasir).
     */
    public function usesTotpTwoFactor(): bool
    {
        return $this->canAccessKasirPanel();
    }

    /**
     * Cek apakah pengguna sudah menyelesaikan aktivasi 2FA TOTP.
     */
    public function hasConfirmedTotp(): bool
    {
        return filled($this->two_factor_secret) && $this->two_factor_confirmed_at !== null;
    }

    /**
     * Hitung jumlah sisa kode pemulihan (recovery codes) yang belum terpakai.
     */
    public function remainingRecoveryCodesCount(): int
    {
        $codes = json_decode((string) $this->two_factor_recovery_codes, true);

        return is_array($codes) ? count($codes) : 0;
    }

    /**
     * Label status akun yang ramah pengguna untuk panel admin.
     */
    public function getAccountStatusLabelAttribute(): string
    {
        if (! $this->isDeactivated()) {
            return 'Aktif';
        }

        return $this->deactivation_reason === 'admin'
            ? 'Nonaktif (Admin)'
            : 'Nonaktif (Inaktif)';
    }

    /**
     * Kelas warna badge status akun untuk panel admin.
     */
    public function getAccountStatusBadgeClassAttribute(): string
    {
        if (! $this->isDeactivated()) {
            return 'green';
        }

        return $this->deactivation_reason === 'admin' ? 'red' : 'amber';
    }

    /**
     * Inisial nama untuk avatar (maksimal dua huruf).
     */
    public function getInitialsAttribute(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name)) ?: [];

        return strtoupper(collect($words)->take(2)->map(fn (string $word): string => mb_substr($word, 0, 1))->implode(''));
    }

    /**
     * Label peran yang ramah pengguna.
     */
    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'admin' => 'Admin',
            'kasir' => 'Kasir',
            default => 'Pelanggan',
        };
    }

    /**
     * Relasi ke dokumen pelanggan (KTP & SIM).
     */
    public function dokumenPelanggan(): HasOne
    {
        return $this->hasOne(DocumentPelanggan::class, 'user_id', 'id');
    }

    /**
     * Relasi ke daftar transaksi sewa mobil.
     */
    public function transaksi(): HasMany
    {
        return $this->hasMany(Transaksi::class, 'user_id', 'id');
    }

    /**
     * Relasi ke sesi chat AI.
     */
    public function sesiChatAi(): HasMany
    {
        return $this->hasMany(SesiChatAi::class, 'user_id', 'id');
    }

    /**
     * Relasi ke daftar pembayaran yang divalidasi oleh staf kasir ini.
     */
    public function pembayaranDivalidasi(): HasMany
    {
        return $this->hasMany(Pembayaran::class, 'kasir_id', 'id');
    }

    /**
     * Relasi ke catatan audit aktivitas milik pengguna ini.
     */
    public function logActivity(): HasMany
    {
        return $this->hasMany(LogActivity::class, 'user_id', 'id');
    }

    /**
     * Kirim email pemulihan kata sandi berbahasa Indonesia dengan template resmi MAZSEH.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $resetUrl = route('password.reset', [
            'token' => $token,
            'email' => $this->email,
        ]);

        $broker = (string) config('auth.defaults.passwords', 'users');
        $expireMinutes = (int) config("auth.passwords.{$broker}.expire", 60);

        Mail::to($this->email)->send(new ResetPasswordMail($this, $resetUrl, $expireMinutes));
    }

    /**
     * Relasi ke kode OTP email 2FA milik pengguna ini.
     */
    public function twoFactorEmailCodes(): HasMany
    {
        return $this->hasMany(TwoFactorEmailCode::class, 'user_id', 'id');
    }

    /**
     * Relasi ke daftar perangkat tepercaya 2FA milik pengguna ini.
     */
    public function twoFactorTrustedDevices(): HasMany
    {
        return $this->hasMany(TwoFactorTrustedDevice::class, 'user_id', 'id');
    }
}
