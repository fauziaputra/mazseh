<?php

namespace App\Services;

use App\Mail\TwoFactorEmailOtpMail;
use App\Models\TwoFactorEmailCode;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    public const EMAIL_OTP_TTL_MINUTES = 5;

    public const EMAIL_OTP_MAX_ATTEMPTS = 5;

    public const EMAIL_OTP_RESEND_SECONDS = 60;

    public const CHALLENGE_SESSION_TTL_MINUTES = 10;

    public const RECOVERY_CODE_COUNT = 8;

    public const TOTP_WINDOW = 1;

    /**
     * Alfabet tidak ambigu untuk kode pemulihan (hindari 0/O dan 1/I).
     */
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Hasilkan kunci rahasia TOTP Base32 baru (32 karakter).
     */
    public function generateTotpSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    /**
     * Bangun URI otpauth:// untuk aplikasi Google Authenticator / Authy.
     */
    public function buildOtpAuthUrl(User $user, string $secret): string
    {
        $issuer = (string) config('app.name', 'MAZSEH');

        return (new Google2FA)->getQRCodeUrl($issuer, $user->email, $secret);
    }

    /**
     * Render QR Code menjadi SVG 100% lokal tanpa layanan eksternal maupun Imagick.
     */
    public function renderQrCodeSvg(string $otpAuthUrl): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(220, 2),
            new SvgImageBackEnd
        );

        $svg = (new Writer($renderer))->writeString($otpAuthUrl);

        return trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/i', '', $svg));
    }

    /**
     * Bersihkan spasi dari input kode verifikasi pengguna.
     */
    public function normalizeCode(string $input): string
    {
        return (string) preg_replace('/\s+/', '', trim($input));
    }

    /**
     * Verifikasi kode 6 digit TOTP saat aktivasi awal atau pergantian perangkat.
     */
    public function verifyTotpCodeForSetup(string $secret, string $code): int|false
    {
        $clean = preg_replace('/\D+/', '', $this->normalizeCode($code)) ?? '';

        if (strlen($clean) !== 6) {
            return false;
        }

        $google2fa = new Google2FA;
        $currentSlice = (int) floor(now()->timestamp / $google2fa->getKeyRegeneration());
        $result = $google2fa->verifyKeyNewer($secret, $clean, 0, self::TOTP_WINDOW, $currentSlice);

        return is_int($result) ? $result : false;
    }

    /**
     * Konfirmasi aktivasi / rotasi TOTP, simpan secret terenkripsi & 8 recovery codes ter-hash, dan kembalikan kode plaintext 1x.
     *
     * @return list<string>|null
     */
    public function confirmTotpSetup(User $user, string $secret, string $code, ?int $actorId = null): ?array
    {
        $slice = $this->verifyTotpCodeForSetup($secret, $code);

        if ($slice === false) {
            return null;
        }

        $generated = $this->generateRecoveryCodesPair();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($generated['hashed'], JSON_THROW_ON_ERROR),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_slice' => $slice,
        ])->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Mengaktifkan / memperbarui 2FA TOTP untuk akun {$user->email}.",
            $actorId ?? $user->id
        );

        return $generated['plain'];
    }

    /**
     * Verifikasi kode TOTP saat login staf dengan perlindungan anti-replay pada jendela 30 detik yang sama.
     */
    public function verifyTotpLogin(User $user, string $code): bool
    {
        if (! $user->hasConfirmedTotp()) {
            return false;
        }

        $clean = preg_replace('/\D+/', '', $this->normalizeCode($code)) ?? '';

        if (strlen($clean) !== 6) {
            return false;
        }

        $google2fa = new Google2FA;
        $currentSlice = (int) floor(now()->timestamp / $google2fa->getKeyRegeneration());
        $oldSlice = $user->two_factor_last_used_slice ?? 0;

        $newSlice = $google2fa->verifyKeyNewer(
            (string) $user->two_factor_secret,
            $clean,
            $oldSlice,
            self::TOTP_WINDOW,
            $currentSlice
        );

        if (! is_int($newSlice)) {
            return false;
        }

        $user->forceFill([
            'two_factor_last_used_slice' => $newSlice,
        ])->save();

        return true;
    }

    /**
     * Hasilkan 8 kode pemulihan acak (format XXXX-XXXX) beserta versi hash-nya untuk penyimpanan aman.
     *
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public function generateRecoveryCodesPair(): array
    {
        $plain = [];
        $hashed = [];
        $alphabetLength = strlen(self::RECOVERY_ALPHABET);

        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, $alphabetLength - 1)];
            }

            $formatted = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
            $plain[] = $formatted;
            $hashed[] = Hash::make($raw);
        }

        return [
            'plain' => $plain,
            'hashed' => $hashed,
        ];
    }

    /**
     * Buat ulang 8 kode pemulihan 2FA baru untuk staf dan hanguskan seluruh kode lama.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User $user): array
    {
        $generated = $this->generateRecoveryCodesPair();

        $user->forceFill([
            'two_factor_recovery_codes' => json_encode($generated['hashed'], JSON_THROW_ON_ERROR),
        ])->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Membuat ulang 8 kode pemulihan 2FA untuk {$user->email}.",
            $user->id
        );

        return $generated['plain'];
    }

    /**
     * Verifikasi dan pakai 1 kode pemulihan sekali pakai (case-insensitive, abaikan spasi/tanda hubung).
     */
    public function consumeRecoveryCode(User $user, string $inputCode): bool
    {
        $normalized = strtoupper(str_replace(['-', ' '], '', trim($inputCode)));

        if ($normalized === '') {
            return false;
        }

        $hashes = json_decode((string) $user->two_factor_recovery_codes, true);

        if (! is_array($hashes) || $hashes === []) {
            return false;
        }

        foreach ($hashes as $index => $hash) {
            if (! is_string($hash)) {
                continue;
            }

            if (Hash::check($normalized, $hash)) {
                unset($hashes[$index]);
                $remaining = array_values($hashes);

                $user->forceFill([
                    'two_factor_recovery_codes' => json_encode($remaining, JSON_THROW_ON_ERROR),
                ])->save();

                $this->activityLog->log(
                    'users',
                    'UPDATE',
                    "Akun {$user->email} login menggunakan kode pemulihan 2FA (sisa: ".count($remaining).').',
                    $user->id
                );

                return true;
            }
        }

        return false;
    }

    /**
     * Reset seluruh konfigurasi TOTP staf, hapus sesi aktifnya, dan catat ke audit log.
     */
    public function resetTotp(User $targetUser, ?int $actorId = null, string $context = 'Admin'): void
    {
        $targetUser->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_slice' => null,
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $targetUser->id)->delete();
        }

        $this->activityLog->log(
            'users',
            'UPDATE',
            "{$context} mereset 2FA TOTP milik {$targetUser->email} dan mengeluarkan sesi aktifnya.",
            $actorId
        );
    }

    /**
     * Terbitkan OTP Email 6 digit baru (hanguskan OTP lama, simpan ter-hash di DB, kirim email).
     */
    public function issueEmailOtp(User $user): string
    {
        TwoFactorEmailCode::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $plainCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        TwoFactorEmailCode::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($plainCode),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::EMAIL_OTP_TTL_MINUTES),
            'created_at' => now(),
        ]);

        Mail::to($user->email)->send(new TwoFactorEmailOtpMail(
            $user,
            $plainCode,
            self::EMAIL_OTP_TTL_MINUTES
        ));

        return $plainCode;
    }

    /**
     * Verifikasi OTP Email 6 digit pelanggan beserta batas waktu 5 menit dan maksimal 5 kali percobaan.
     *
     * @return array{ok: bool, reason: 'valid'|'missing'|'expired'|'exhausted'|'invalid', remaining_attempts: int}
     */
    public function verifyEmailOtp(User $user, string $inputCode): array
    {
        $record = TwoFactorEmailCode::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $record) {
            return [
                'ok' => false,
                'reason' => 'missing',
                'remaining_attempts' => 0,
            ];
        }

        if ($record->isExpired()) {
            $record->update(['consumed_at' => now()]);

            return [
                'ok' => false,
                'reason' => 'expired',
                'remaining_attempts' => 0,
            ];
        }

        $clean = preg_replace('/\D+/', '', $this->normalizeCode($inputCode)) ?? '';

        if ($clean !== '' && Hash::check($clean, $record->code_hash)) {
            $record->update(['consumed_at' => now()]);

            if ($user->email_verified_at === null) {
                $user->forceFill([
                    'email_verified_at' => now(),
                ])->save();
            }

            return [
                'ok' => true,
                'reason' => 'valid',
                'remaining_attempts' => 0,
            ];
        }

        $attempts = $record->attempts + 1;

        if ($attempts >= self::EMAIL_OTP_MAX_ATTEMPTS) {
            $record->update([
                'attempts' => $attempts,
                'consumed_at' => now(),
            ]);

            return [
                'ok' => false,
                'reason' => 'exhausted',
                'remaining_attempts' => 0,
            ];
        }

        $record->update(['attempts' => $attempts]);

        return [
            'ok' => false,
            'reason' => 'invalid',
            'remaining_attempts' => self::EMAIL_OTP_MAX_ATTEMPTS - $attempts,
        ];
    }

    /**
     * Samarkan sebagian alamat email untuk ditampilkan pada halaman verifikasi OTP.
     */
    public function maskEmail(string $email): string
    {
        $parts = explode('@', trim($email), 2);

        if (count($parts) !== 2) {
            return '***';
        }

        [$local, $domain] = $parts;
        $length = mb_strlen($local);

        if ($length <= 1) {
            $maskedLocal = '*';
        } elseif ($length === 2) {
            $maskedLocal = mb_substr($local, 0, 1).'***';
        } else {
            $maskedLocal = mb_substr($local, 0, 2).'***';
        }

        return "{$maskedLocal}@{$domain}";
    }

    /**
     * Tentukan apakah banner bantuan dev OTP lokal boleh ditampilkan (hanya saat local + mail.default = log).
     */
    public function shouldShowDevOtpBanner(): bool
    {
        return app()->environment('local') && config('mail.default') === 'log';
    }
}
