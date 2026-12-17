<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom batas waktu pembayaran dan indeks pencarian status kedaluwarsa.
     */
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            $table->timestamp('batas_bayar_at')->nullable()->after('waktu_pesan');
            $table->index(['status_pesanan', 'batas_bayar_at'], 'transaksi_status_batas_bayar_idx');
        });
    }

    /**
     * Kembalikan perubahan skema tabel transaksi.
     */
    public function down(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            $table->dropIndex('transaksi_status_batas_bayar_idx');
            $table->dropColumn('batas_bayar_at');
        });
    }
};
