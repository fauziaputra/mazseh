<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel two_factor_trusted_devices untuk menyimpan token perangkat tepercaya 2FA ter-hash.
     */
    public function up(): void
    {
        if (! Schema::hasTable('two_factor_trusted_devices')) {
            Schema::create('two_factor_trusted_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('selector', 32)->unique();
                $table->string('token_hash', 64);
                $table->string('user_agent_hash', 64);
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'expires_at']);
            });
        }
    }

    /**
     * Hapus tabel two_factor_trusted_devices.
     */
    public function down(): void
    {
        Schema::dropIfExists('two_factor_trusted_devices');
    }
};
