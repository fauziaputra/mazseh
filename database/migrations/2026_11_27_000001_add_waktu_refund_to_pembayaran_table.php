<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom waktu pencairan refund pada tabel pembayaran.
     */
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            if (! Schema::hasColumn('pembayaran', 'waktu_refund')) {
                $table->timestamp('waktu_refund')->nullable()->after('metode_refund');
            }
        });
    }

    /**
     * Hapus kolom waktu pencairan refund pada tabel pembayaran.
     */
    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            if (Schema::hasColumn('pembayaran', 'waktu_refund')) {
                $table->dropColumn('waktu_refund');
            }
        });
    }
};
