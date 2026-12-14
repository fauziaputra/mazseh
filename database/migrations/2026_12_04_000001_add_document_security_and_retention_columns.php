<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom keamanan berkas identitas, retensi dokumen, dan aksi audit baru.
     */
    public function up(): void
    {
        Schema::table('document_pelanggan', function (Blueprint $table): void {
            $table->string('file_ktp', 255)->nullable()->change();
            $table->string('file_sim', 255)->nullable()->change();

            if (! Schema::hasColumn('document_pelanggan', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('catatan_verifikasi');
            }

            if (! Schema::hasColumn('document_pelanggan', 'verified_by')) {
                $table->unsignedBigInteger('verified_by')->nullable()->after('verified_at');
                $table->foreign('verified_by')->references('id')->on('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('document_pelanggan', 'files_purged_at')) {
                $table->timestamp('files_purged_at')->nullable()->after('verified_by');
            }
        });

        DB::table('document_pelanggan')
            ->where('status_verifikasi', 'disetujui')
            ->whereNull('verified_at')
            ->update(['verified_at' => DB::raw('COALESCE(updated_at, created_at)')]);

        Schema::table('transaksi', function (Blueprint $table): void {
            if (! Schema::hasColumn('transaksi', 'waktu_selesai')) {
                $table->timestamp('waktu_selesai')->nullable()->after('waktu_pesan');
            }
        });

        DB::table('transaksi')
            ->whereIn('status_pesanan', ['selesai', 'dibatalkan'])
            ->whereNull('waktu_selesai')
            ->update(['waktu_selesai' => DB::raw('COALESCE(tanggal_selesai, waktu_pesan)')]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE log_activity MODIFY COLUMN jenis_aksi ENUM('INSERT', 'UPDATE', 'DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT', 'VIEW_DOCUMENT', 'SYSTEM_MAINTENANCE') NOT NULL");
        } else {
            Schema::table('log_activity', function (Blueprint $table): void {
                $table->string('jenis_aksi', 30)->change();
            });
        }
    }

    /**
     * Kembalikan perubahan skema keamanan berkas identitas dan retensi dokumen.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE log_activity SET jenis_aksi = 'UPDATE' WHERE jenis_aksi IN ('VIEW_DOCUMENT', 'SYSTEM_MAINTENANCE')");
            DB::statement("ALTER TABLE log_activity MODIFY COLUMN jenis_aksi ENUM('INSERT', 'UPDATE', 'DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT') NOT NULL");
        }

        Schema::table('transaksi', function (Blueprint $table): void {
            if (Schema::hasColumn('transaksi', 'waktu_selesai')) {
                $table->dropColumn('waktu_selesai');
            }
        });

        DB::table('document_pelanggan')->whereNull('file_ktp')->update(['file_ktp' => '']);
        DB::table('document_pelanggan')->whereNull('file_sim')->update(['file_sim' => '']);

        Schema::table('document_pelanggan', function (Blueprint $table): void {
            if (Schema::hasColumn('document_pelanggan', 'verified_by')) {
                $table->dropForeign(['verified_by']);
                $table->dropColumn('verified_by');
            }

            if (Schema::hasColumn('document_pelanggan', 'verified_at')) {
                $table->dropColumn('verified_at');
            }

            if (Schema::hasColumn('document_pelanggan', 'files_purged_at')) {
                $table->dropColumn('files_purged_at');
            }

            $table->string('file_ktp', 255)->nullable(false)->change();
            $table->string('file_sim', 255)->nullable(false)->change();
        });
    }
};
