<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buat tabel penyimpanan pesan masuk dari halaman Hubungi Kami.
     */
    public function up(): void
    {
        Schema::create('pesan_kontak', function (Blueprint $table): void {
            $table->id('id_pesan');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama', 80);
            $table->string('email', 120);
            $table->string('topik', 60);
            $table->text('pesan');
            $table->enum('status', ['baru', 'dibaca', 'selesai'])->default('baru');
            $table->text('catatan_admin')->nullable();
            $table->foreignId('ditangani_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ditangani_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'pesan_kontak_status_created_idx');
        });
    }

    /**
     * Hapus tabel pesan_kontak.
     */
    public function down(): void
    {
        Schema::dropIfExists('pesan_kontak');
    }
};
