<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ResetTwoFactorCommand extends Command
{
    /**
     * Nama dan signature perintah Artisan darurat reset 2FA TOTP.
     *
     * @var string
     */
    protected $signature = 'mazseh:reset-2fa {email : Alamat email akun staf (admin/kasir) yang akan direset TOTP-nya}';

    /**
     * Deskripsi perintah Artisan.
     *
     * @var string
     */
    protected $description = 'Reset darurat 2FA TOTP untuk akun staf (Admin/Kasir) dan keluarkan seluruh sesi aktifnya.';

    /**
     * Jalankan reset 2FA TOTP untuk akun staf berdasarkan email.
     */
    public function handle(TwoFactorService $twoFactor): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("Pengguna dengan email {$email} tidak ditemukan.");

            return self::FAILURE;
        }

        if (! $user->usesTotpTwoFactor()) {
            $this->error("Reset TOTP hanya berlaku untuk akun staf (admin/kasir). Akun {$email} memiliki peran {$user->role}.");

            return self::FAILURE;
        }

        $twoFactor->resetTotp($user, null, 'CLI Darurat');

        $this->info("2FA TOTP untuk akun {$user->email} ({$user->role_label}) berhasil direset dan seluruh sesi aktif telah dikeluarkan. Staf akan diminta melakukan setup Authenticator ulang saat login berikutnya.");

        return self::SUCCESS;
    }
}
