<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom penanda pengiriman pengingat batas pembayaran agar tidak dikirim berulang.
     */
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            $table->timestamp('pengingat_bayar_at')->nullable()->after('batas_bayar_at');
        });
    }

    /**
     * Hapus kolom pengingat_bayar_at dari tabel transaksi.
     */
    public function down(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            $table->dropColumn('pengingat_bayar_at');
        });
    }
};
