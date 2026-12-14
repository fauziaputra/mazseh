<?php

namespace App\Console\Commands;

use App\Services\DocumentRetentionService;
use Illuminate\Console\Command;

class PurgeExpiredDocumentsCommand extends Command
{
    /**
     * Nama dan signature perintah Artisan.
     *
     * @var string
     */
    protected $signature = 'mazseh:purge-expired-documents {--dry-run : Simulasikan tanpa menghapus file atau mengubah database}';

    /**
     * Deskripsi perintah Artisan.
     *
     * @var string
     */
    protected $description = 'Hapus otomatis file fisik KTP & SIM pelanggan yang melewati masa retensi 7 hari.';

    /**
     * Jalankan pembersihan retensi dokumen identitas pelanggan.
     */
    public function handle(DocumentRetentionService $retentionService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $retentionService->purgeExpiredDocuments(null, $dryRun);
        $prefix = $dryRun ? '[DRY-RUN] ' : '';

        $this->info(
            "{$prefix}Retensi dokumen selesai: {$summary['checked']} diperiksa, {$summary['purged']} memenuhi syarat hapus ({$summary['kept_verified']} tetap disetujui, {$summary['reset_to_unuploaded']} dikembalikan ke belum_upload)."
        );

        return self::SUCCESS;
    }
}
