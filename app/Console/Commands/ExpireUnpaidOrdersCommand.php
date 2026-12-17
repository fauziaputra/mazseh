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
    protected $description = 'Batalkan otomatis pesanan kedaluwarsa dan kirim pengingat pembayaran sebelum tenggat berakhir.';

    /**
     * Jalankan pemeriksaan, pembatalan otomatis pesanan kedaluwarsa, dan pengiriman pengingat pembayaran.
     */
    public function handle(TransaksiService $transaksiService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $transaksiService->expireOverdueOrders($dryRun);
        $reminderSummary = $transaksiService->sendPaymentReminders($dryRun);
        $prefix = $dryRun ? '[DRY-RUN] ' : '';

        $this->info(
            "{$prefix}Pemeriksaan batas bayar selesai: {$summary['checked']} diperiksa, {$summary['expired']} pesanan dibatalkan otomatis, {$reminderSummary['reminded']} pengingat pembayaran dikirim."
        );

        return self::SUCCESS;
    }
}
