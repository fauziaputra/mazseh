<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom siklus hidup inaktivitas akun pada tabel users dan perluas jenis_aksi log_activity secara idempoten.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'last_activity_at')) {
                $table->timestamp('last_activity_at')->nullable()->index()->after('remember_token');
            }

            if (! Schema::hasColumn('users', 'deactivated_at')) {
                $table->timestamp('deactivated_at')->nullable()->index()->after('last_activity_at');
            }

            if (! Schema::hasColumn('users', 'deactivation_reason')) {
                $table->string('deactivation_reason', 30)->nullable()->after('deactivated_at');
            }

            if (! Schema::hasColumn('users', 'inactivity_warning_sent_at')) {
                $table->timestamp('inactivity_warning_sent_at')->nullable()->after('deactivation_reason');
            }

            if (! Schema::hasColumn('users', 'reactivation_nonce')) {
                $table->string('reactivation_nonce', 64)->nullable()->after('inactivity_warning_sent_at');
            }
        });

        DB::table('users')
            ->whereNull('last_activity_at')
            ->update([
                'last_activity_at' => DB::raw('COALESCE(updated_at, created_at, CURRENT_TIMESTAMP)'),
            ]);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE log_activity MODIFY COLUMN jenis_aksi ENUM('INSERT', 'UPDATE', 'DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT', 'VIEW_DOCUMENT', 'SYSTEM_MAINTENANCE') NOT NULL");
        } else {
            Schema::table('log_activity', function (Blueprint $table): void {
                $table->string('jenis_aksi', 30)->change();
            });
        }
    }

    /**
     * Hapus kolom siklus hidup inaktivitas akun dari tabel users.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'reactivation_nonce')) {
                $table->dropColumn('reactivation_nonce');
            }

            if (Schema::hasColumn('users', 'inactivity_warning_sent_at')) {
                $table->dropColumn('inactivity_warning_sent_at');
            }

            if (Schema::hasColumn('users', 'deactivation_reason')) {
                $table->dropColumn('deactivation_reason');
            }

            if (Schema::hasColumn('users', 'deactivated_at')) {
                $table->dropColumn('deactivated_at');
            }

            if (Schema::hasColumn('users', 'last_activity_at')) {
                $table->dropColumn('last_activity_at');
            }
        });
    }
};
