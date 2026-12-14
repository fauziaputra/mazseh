<?php

namespace App\Console\Commands;

use App\Services\AccountLifecycleService;
use Illuminate\Console\Command;

class ProcessInactiveUsersCommand extends Command
{
    /**
     * Nama dan signature perintah Artisan.
     *
     * @var string
     */
    protected $signature = 'mazseh:process-inactive-users {--dry-run : Simulasikan tanpa mengirim email atau menonaktifkan akun}';

    /**
     * Deskripsi perintah Artisan.
     *
     * @var string
     */
    protected $description = 'Kirim peringatan H-7 dan nonaktifkan otomatis akun pelanggan yang tidak aktif selama 30 hari.';

    /**
     * Jalankan pemeriksaan inaktivitas akun pelanggan.
     */
    public function handle(AccountLifecycleService $accountLifecycle): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $accountLifecycle->processInactiveCustomers(null, $dryRun);
        $prefix = $dryRun ? '[DRY-RUN] ' : '';

        $this->info(
            "{$prefix}Pemrosesan akun tidak aktif selesai: {$summary['warned']} email peringatan H-7, {$summary['deactivated']} akun pelanggan dinonaktifkan, {$summary['skipped_active_orders']} dilewati karena masih memiliki transaksi aktif."
        );

        return self::SUCCESS;
    }
}
