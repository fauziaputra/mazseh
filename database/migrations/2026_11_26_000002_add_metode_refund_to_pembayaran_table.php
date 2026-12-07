<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah kolom metode pencairan refund pada tabel pembayaran.
     */
    public function up(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            if (! Schema::hasColumn('pembayaran', 'metode_refund')) {
                $table->string('metode_refund', 50)->nullable()->after('status_refund');
            }
        });
    }

    /**
     * Hapus kolom metode pencairan refund pada tabel pembayaran.
     */
    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $table): void {
            if (Schema::hasColumn('pembayaran', 'metode_refund')) {
                $table->dropColumn('metode_refund');
            }
        });
    }
};
