<?php

namespace App\Console\Commands;

use App\Services\TransaksiService;
use Illuminate\Console\Command;

class ExpireUnpaidOrdersCommand extends Command
{
    /**
     * Nama dan signature perintah Artisan.
     *
     * @var string
     */
    protected $signature = 'mazseh:expire-unpaid-orders {--dry-run : Simulasikan tanpa membatalkan transaksi}';

    /**
     * Deskripsi perintah Artisan.
     *
     * @var string
     */
    protected $description = 'Batalkan otomatis pesanan belum dibayar yang melewati batas waktu pembayaran.';

    /**
     * Jalankan pemeriksaan dan pembatalan otomatis pesanan kedaluwarsa.
     */
    public function handle(TransaksiService $transaksiService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $transaksiService->expireOverdueOrders($dryRun);
        $prefix = $dryRun ? '[DRY-RUN] ' : '';

        $this->info(
            "{$prefix}Pemeriksaan batas bayar selesai: {$summary['checked']} diperiksa, {$summary['expired']} pesanan dibatalkan otomatis."
        );

        return self::SUCCESS;
    }
}
