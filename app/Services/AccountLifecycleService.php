<?php

namespace App\Services;

use App\Mail\AccountDeactivatedMail;
use App\Mail\AccountInactivityWarningMail;
use App\Mail\AccountReactivationMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AccountLifecycleService
{
    public const WARNING_AFTER_DAYS = 23;

    public const DEACTIVATE_AFTER_DAYS = 30;

    public const REACTIVATION_LINK_MINUTES = 30;

    public const ACTIVITY_THROTTLE_MINUTES = 30;

    public const REASON_INACTIVITY = 'inactivity';

    public const REASON_ADMIN = 'admin';

    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Perbarui waktu aktivitas terakhir pengguna dengan throttle 30 menit tanpa mengubah updated_at.
     */
    public function touchActivity(User $user, bool $force = false): void
    {
        if ($user->isDeactivated()) {
            return;
        }

        if (! $force && $user->last_activity_at && $user->last_activity_at->gt(now()->subMinutes(self::ACTIVITY_THROTTLE_MINUTES))) {
            return;
        }

        $user->timestamps = false;
        $user->forceFill([
            'last_activity_at' => now(),
            'inactivity_warning_sent_at' => null,
        ])->saveQuietly();
        $user->timestamps = true;
    }

    /**
     * Proses pelanggan yang tidak aktif: kirim peringatan H-7 dan nonaktifkan otomatis pada hari ke-30.
     *
     * @return array{warned: int, deactivated: int, skipped_active_orders: int}
     */
    public function processInactiveCustomers(?int $actorUserId = null, bool $dryRun = false): array
    {
        $deactivateCutoff = now()->subDays(self::DEACTIVATE_AFTER_DAYS);
        $warningCutoff = now()->subDays(self::WARNING_AFTER_DAYS);

        $candidates = User::query()
            ->where('role', 'pelanggan')
            ->whereNull('deactivated_at')
            ->whereRaw('COALESCE(last_activity_at, created_at) <= ?', [$warningCutoff->toDateTimeString()])
            ->get();

        $warned = 0;
        $deactivated = 0;
        $skippedActiveOrders = 0;

        foreach ($candidates as $customer) {
            if ($customer->hasActiveTransactions()) {
                $skippedActiveOrders++;

                continue;
            }

            $lastActive = $customer->last_activity_at ?? $customer->created_at;

            if ($lastActive === null) {
                continue;
            }

            if ($lastActive->lessThanOrEqualTo($deactivateCutoff)) {
                $deactivated++;

                if (! $dryRun) {
                    $deactivatedCustomer = $this->deactivateAccount($customer, self::REASON_INACTIVITY, $actorUserId);
                    Mail::to($deactivatedCustomer->email)->send(new AccountDeactivatedMail($deactivatedCustomer));
                }
            } elseif ($customer->inactivity_warning_sent_at === null) {
                $warned++;

                if (! $dryRun) {
                    $customer->forceFill([
                        'inactivity_warning_sent_at' => now(),
                    ])->save();

                    Mail::to($customer->email)->send(new AccountInactivityWarningMail(
                        $customer,
                        self::DEACTIVATE_AFTER_DAYS - self::WARNING_AFTER_DAYS
                    ));

                    $this->activityLog->log(
                        'users',
                        'SYSTEM_MAINTENANCE',
                        "Mengirim email peringatan H-7 inaktivitas ke {$customer->email}.",
                        $actorUserId
                    );
                }
            }
        }

        return [
            'warned' => $warned,
            'deactivated' => $deactivated,
            'skipped_active_orders' => $skippedActiveOrders,
        ];
    }

    /**
     * Nonaktifkan akun pengguna, hapus sesi aktifnya, dan catat jejak audit.
     */
    public function deactivateAccount(User $user, string $reason, ?int $actorUserId = null): User
    {
        if (! in_array($reason, [self::REASON_INACTIVITY, self::REASON_ADMIN], true)) {
            throw new InvalidArgumentException("Alasan penonaktifan akun tidak valid: {$reason}");
        }

        if ($reason === self::REASON_INACTIVITY && ! $user->isPelanggan()) {
            throw new InvalidArgumentException('Penonaktifan otomatis karena inaktivitas hanya berlaku untuk role pelanggan.');
        }

        $user->forceFill([
            'deactivated_at' => now(),
            'deactivation_reason' => $reason,
            'reactivation_nonce' => null,
        ])->save();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if (Schema::hasTable('two_factor_trusted_devices')) {
            DB::table('two_factor_trusted_devices')->where('user_id', $user->id)->delete();
        }

        if ($reason === self::REASON_INACTIVITY) {
            $this->activityLog->log(
                'users',
                'SYSTEM_MAINTENANCE',
                "Menonaktifkan otomatis akun pelanggan {$user->email} karena tidak aktif selama 30 hari.",
                $actorUserId
            );
        } else {
            $this->activityLog->log(
                'users',
                'UPDATE',
                "Admin menonaktifkan akun {$user->email} secara manual.",
                $actorUserId
            );
        }

        return $user->fresh();
    }

    /**
     * Buat tautan aktivasi sementara (30 menit, sekali pakai) dan kirimkan ke email pelanggan.
     */
    public function sendReactivationLink(User $user): string
    {
        if (! $user->isDeactivatedForInactivity()) {
            throw new InvalidArgumentException('Hanya akun yang dinonaktifkan karena tidak aktif yang dapat menerima tautan aktivasi.');
        }

        $nonce = Str::random(64);

        $user->forceFill([
            'reactivation_nonce' => $nonce,
        ])->save();

        $url = URL::temporarySignedRoute(
            'account.reactivate.verify',
            now()->addMinutes(self::REACTIVATION_LINK_MINUTES),
            ['user' => $user->id, 'nonce' => $nonce]
        );

        Mail::to($user->email)->send(new AccountReactivationMail(
            $user,
            $url,
            self::REACTIVATION_LINK_MINUTES
        ));

        return $url;
    }

    /**
     * Selesaikan aktivasi kembali akun pelanggan melalui nonce sekali pakai pada tautan email.
     */
    public function completeEmailReactivation(User $user, string $nonce): bool
    {
        if (! $user->isDeactivatedForInactivity()) {
            return false;
        }

        if (blank($user->reactivation_nonce) || ! hash_equals((string) $user->reactivation_nonce, $nonce)) {
            return false;
        }

        $user->forceFill([
            'deactivated_at' => null,
            'deactivation_reason' => null,
            'inactivity_warning_sent_at' => null,
            'reactivation_nonce' => null,
            'last_activity_at' => now(),
        ])->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Pelanggan {$user->email} mengaktifkan kembali akunnya melalui tautan email.",
            $user->id
        );

        return true;
    }

    /**
     * Aktifkan kembali akun pengguna secara manual oleh Admin dan catat ke audit log.
     */
    public function reactivateByAdmin(User $user, User $admin): User
    {
        $user->forceFill([
            'deactivated_at' => null,
            'deactivation_reason' => null,
            'inactivity_warning_sent_at' => null,
            'reactivation_nonce' => null,
            'last_activity_at' => now(),
        ])->save();

        $this->activityLog->log(
            'users',
            'UPDATE',
            "Admin {$admin->email} mengaktifkan kembali akun {$user->email}.",
            $admin->id
        );

        return $user->fresh();
    }

    /**
     * Samarkan sebagian alamat email untuk ditampilkan di halaman pemberitahuan akun nonaktif.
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
}
