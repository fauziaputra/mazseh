<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom 2FA TOTP pada tabel users dan buat tabel two_factor_email_codes untuk OTP Email pelanggan.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('password');
            }

            if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            }

            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            }

            if (! Schema::hasColumn('users', 'two_factor_last_used_slice')) {
                $table->unsignedBigInteger('two_factor_last_used_slice')->nullable()->after('two_factor_confirmed_at');
            }
        });

        if (! Schema::hasTable('two_factor_email_codes')) {
            Schema::create('two_factor_email_codes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('code_hash');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'consumed_at', 'expires_at']);
            });
        }
    }

    /**
     * Hapus tabel two_factor_email_codes dan 4 kolom 2FA pada tabel users.
     */
    public function down(): void
    {
        Schema::dropIfExists('two_factor_email_codes');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'two_factor_last_used_slice')) {
                $table->dropColumn('two_factor_last_used_slice');
            }

            if (Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->dropColumn('two_factor_confirmed_at');
            }

            if (Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $table->dropColumn('two_factor_recovery_codes');
            }

            if (Schema::hasColumn('users', 'two_factor_secret')) {
                $table->dropColumn('two_factor_secret');
            }
        });
    }
};
