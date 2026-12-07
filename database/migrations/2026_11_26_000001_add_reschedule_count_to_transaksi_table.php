<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom penghitung jumlah reschedule pada tabel transaksi.
     */
    public function up(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            if (! Schema::hasColumn('transaksi', 'reschedule_count')) {
                $table->unsignedTinyInteger('reschedule_count')->default(0)->after('status_pesanan');
            }
        });
    }

    /**
     * Hapus kolom penghitung jumlah reschedule pada tabel transaksi.
     */
    public function down(): void
    {
        Schema::table('transaksi', function (Blueprint $table): void {
            if (Schema::hasColumn('transaksi', 'reschedule_count')) {
                $table->dropColumn('reschedule_count');
            }
        });
    }
};
