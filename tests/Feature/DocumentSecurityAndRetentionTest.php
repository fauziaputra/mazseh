<?php

namespace Tests\Feature;

use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\LogActivity;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\DocumentSecurityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentSecurityAndRetentionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Gambar PNG 1x1 valid.
     */
    private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Unggahan KTP/SIM dienkripsi AES-256 di disk, metadata EXIF dihapus, dekripsi on-the-fly valid, dan file lama terhapus saat upload ulang.
     */
    public function test_ktp_dan_sim_dienkripsi_di_disk_strip_exif_dan_file_lama_terhapus_saat_upload_ulang(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => 'pelanggan', 'phone' => '081234567890']);
        $exifSecret = 'GPS_SECRET_KLATEN_DEVICE_TEST_999';
        $jpegWithExif = $this->makeJpegWithExifMarker($exifSecret);
        $rawPng = base64_decode(self::TINY_PNG);

        $this->assertStringContainsString($exifSecret, $jpegWithExif);

        $this->actingAs($owner)->put(route('profile.update'), [
            'name' => $owner->name,
            'email' => $owner->email,
            'phone' => '081234567890',
            'file_ktp' => UploadedFile::fake()->createWithContent('ktp-exif.jpg', $jpegWithExif),
            'file_sim' => UploadedFile::fake()->createWithContent('sim.png', $rawPng),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $document = $owner->dokumenPelanggan()->firstOrFail();
        $oldKtpPath = $document->file_ktp;
        $simPath = $document->file_sim;

        $this->assertNotNull($oldKtpPath);
        $this->assertNotNull($simPath);
        $this->assertStringEndsWith('.enc', $oldKtpPath);
        $this->assertStringEndsWith('.enc', $simPath);

        Storage::disk('local')->assertExists($oldKtpPath);
        Storage::disk('local')->assertExists($simPath);

        $storedKtpRaw = (string) Storage::disk('local')->get($oldKtpPath);
        $storedSimRaw = (string) Storage::disk('local')->get($simPath);

        $this->assertStringStartsWith(DocumentSecurityService::ENCRYPTION_PREFIX, $storedKtpRaw);
        $this->assertStringNotContainsString($exifSecret, $storedKtpRaw);
        $this->assertStringNotContainsString("\xFF\xD8\xFF", $storedKtpRaw);

        $this->assertStringStartsWith(DocumentSecurityService::ENCRYPTION_PREFIX, $storedSimRaw);
        $this->assertStringNotContainsString("\x89PNG", $storedSimRaw);

        // Dekripsi on-the-fly untuk KTP (dikonversi ke WebP tanpa EXIF)
        $ktpResponse = $this->actingAs($owner)->get(route('files.document', [$owner->id, 'ktp']));
        $ktpResponse->assertOk();
        $ktpResponse->assertHeader('Content-Type', 'image/webp');
        $ktpResponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $ktpResponse->headers->get('Cache-Control'));

        $decryptedKtpBytes = (string) $ktpResponse->getContent();
        $this->assertStringNotContainsString($exifSecret, $decryptedKtpBytes);
        $ktpImageInfo = getimagesizefromstring($decryptedKtpBytes);
        $this->assertIsArray($ktpImageInfo);
        $this->assertSame('image/webp', $ktpImageInfo['mime']);

        // Dekripsi on-the-fly untuk SIM (dikonversi ke WebP)
        $simResponse = $this->actingAs($owner)->get(route('files.document', [$owner->id, 'sim']));
        $simResponse->assertOk();
        $simResponse->assertHeader('Content-Type', 'image/webp');
        $this->assertStringContainsString('no-store', (string) $simResponse->headers->get('Cache-Control'));

        $simImageInfo = getimagesizefromstring((string) $simResponse->getContent());
        $this->assertIsArray($simImageInfo);
        $this->assertSame('image/webp', $simImageInfo['mime']);

        // Upload ulang KTP kedua kali -> path berubah dan file lama terhapus dari disk
        $this->actingAs($owner)->put(route('profile.update'), [
            'name' => $owner->name,
            'email' => $owner->email,
            'phone' => '081234567890',
            'file_ktp' => UploadedFile::fake()->createWithContent('ktp-baru.png', $rawPng),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $newKtpPath = $document->fresh()->file_ktp;
        $this->assertNotNull($newKtpPath);
        $this->assertNotSame($oldKtpPath, $newKtpPath);
        Storage::disk('local')->assertExists($newKtpPath);
        Storage::disk('local')->assertMissing($oldKtpPath);
    }

    /**
     * File dokumen lama di disk lokal yang belum terenkripsi tetap dapat dibaca dengan normal.
     */
    public function test_backward_compatibility_membaca_file_dokumen_lama_yang_belum_terenkripsi(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => 'pelanggan']);
        $rawPng = base64_decode(self::TINY_PNG);
        $legacyPath = 'documents/legacy-'.Str::lower(Str::random(6)).'.png';

        Storage::disk('local')->put($legacyPath, $rawPng);

        DocumentPelanggan::create([
            'user_id' => $owner->id,
            'file_ktp' => $legacyPath,
            'file_sim' => null,
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        $response = $this->actingAs($owner)->get(route('files.document', [$owner->id, 'ktp']));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $imageInfo = getimagesizefromstring((string) $response->getContent());
        $this->assertIsArray($imageInfo);
        $this->assertSame('image/png', $imageInfo['mime']);
    }

    /**
     * Akses staf ke foto KTP/SIM mencatat audit log VIEW_DOCUMENT, pemilik tidak mencatat, dan pelanggan lain ditolak 403.
     */
    public function test_akses_staf_ke_ktp_mencatat_audit_log_view_document_sedangkan_pemilik_tidak(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200001111']);
        $otherCustomer = User::factory()->create(['role' => 'pelanggan']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $admin = User::factory()->create(['role' => 'admin']);

        $securityService = app(DocumentSecurityService::class);
        $rawPng = base64_decode(self::TINY_PNG);
        $ktpPath = $securityService->storeEncryptedDocument(UploadedFile::fake()->createWithContent('ktp.png', $rawPng));
        $simPath = $securityService->storeEncryptedDocument(UploadedFile::fake()->createWithContent('sim.png', $rawPng));

        DocumentPelanggan::create([
            'user_id' => $owner->id,
            'file_ktp' => $ktpPath,
            'file_sim' => $simPath,
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        // 1. Pemilik membuka fotonya sendiri -> tidak ada log VIEW_DOCUMENT
        $this->actingAs($owner)->get(route('files.document', [$owner->id, 'ktp']))->assertOk();

        $this->assertFalse(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'VIEW_DOCUMENT')
                ->where('user_id', $owner->id)
                ->exists()
        );

        // 2. Kasir membuka KTP pelanggan -> tercatat VIEW_DOCUMENT
        $this->actingAs($kasir)->get(route('files.document', [$owner->id, 'ktp']))->assertOk();

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'VIEW_DOCUMENT')
                ->where('user_id', $kasir->id)
                ->where('keterangan', 'like', "%KTP%{$owner->email}%")
                ->exists()
        );

        // 3. Admin membuka SIM pelanggan -> tercatat VIEW_DOCUMENT
        $this->actingAs($admin)->get(route('files.document', [$owner->id, 'sim']))->assertOk();

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'VIEW_DOCUMENT')
                ->where('user_id', $admin->id)
                ->where('keterangan', 'like', "%SIM%{$owner->email}%")
                ->exists()
        );

        // 4. Pelanggan lain ditolak 403 dan tidak mencatat VIEW_DOCUMENT
        $this->actingAs($otherCustomer)->get(route('files.document', [$owner->id, 'ktp']))->assertForbidden();

        $this->assertFalse(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'VIEW_DOCUMENT')
                ->where('user_id', $otherCustomer->id)
                ->exists()
        );
    }

    /**
     * Auto-purge 7 hari menjaga file dokumen jika ada transaksi aktif, refund menunggu proses, atau transaksi baru selesai < 7 hari.
     */
    public function test_auto_purge_7_hari_menjaga_dokumen_saat_transaksi_aktif_atau_refund_menunggu(): void
    {
        Storage::fake('local');

        $car = $this->createCar();

        // 1. Pelanggan dengan transaksi aktif (sedang_disewa) dan dokumen berumur 10 hari -> TIDAK dihapus
        $activeCustomer = User::factory()->create(['role' => 'pelanggan']);
        $activeKtp = 'documents/active-ktp.enc';
        $activeSim = 'documents/active-sim.enc';
        Storage::disk('local')->put($activeKtp, 'MAZSEH_ENC_V1:dummy');
        Storage::disk('local')->put($activeSim, 'MAZSEH_ENC_V1:dummy');

        $activeDoc = DocumentPelanggan::create([
            'user_id' => $activeCustomer->id,
            'file_ktp' => $activeKtp,
            'file_sim' => $activeSim,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(10),
        ]);
        DB::table('document_pelanggan')
            ->where('id_dokumen', $activeDoc->id_dokumen)
            ->update(['updated_at' => now()->subDays(10)]);

        Transaksi::create([
            'user_id' => $activeCustomer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-ACT'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(2)->toDateString(),
            'total_harga' => 900000,
            'status_pesanan' => 'sedang_disewa',
            'waktu_pesan' => now()->subDays(2),
        ]);

        // 2. Pelanggan dengan transaksi dibatalkan > 7 hari namun refund masih menunggu_proses -> TIDAK dihapus
        $refundCustomer = User::factory()->create(['role' => 'pelanggan']);
        $refundKtp = 'documents/refund-ktp.enc';
        Storage::disk('local')->put($refundKtp, 'MAZSEH_ENC_V1:dummy');

        $refundDoc = DocumentPelanggan::create([
            'user_id' => $refundCustomer->id,
            'file_ktp' => $refundKtp,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(12),
        ]);
        DB::table('document_pelanggan')
            ->where('id_dokumen', $refundDoc->id_dokumen)
            ->update(['updated_at' => now()->subDays(10)]);

        $cancelledOrder = Transaksi::create([
            'user_id' => $refundCustomer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-RFD'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->subDays(12)->toDateString(),
            'tanggal_selesai' => now()->subDays(10)->toDateString(),
            'total_harga' => 600000,
            'status_pesanan' => 'dibatalkan',
            'alasan_batal' => 'Batal perjalanan',
            'waktu_pesan' => now()->subDays(13),
            'waktu_selesai' => now()->subDays(10),
        ]);

        Pembayaran::create([
            'id_transaksi' => $cancelledOrder->id_transaksi,
            'jumlah_bayar' => 600000,
            'status_pembayaran' => 'lunas',
            'status_refund' => 'menunggu_proses',
            'metode_pembayaran' => 'Transfer bank',
            'waktu_bayar' => now()->subDays(13),
        ]);

        // 3. Pelanggan dengan transaksi selesai baru 3 hari lalu -> TIDAK dihapus
        $recentCustomer = User::factory()->create(['role' => 'pelanggan']);
        $recentKtp = 'documents/recent-ktp.enc';
        Storage::disk('local')->put($recentKtp, 'MAZSEH_ENC_V1:dummy');

        $recentDoc = DocumentPelanggan::create([
            'user_id' => $recentCustomer->id,
            'file_ktp' => $recentKtp,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(12),
        ]);
        DB::table('document_pelanggan')
            ->where('id_dokumen', $recentDoc->id_dokumen)
            ->update(['updated_at' => now()->subDays(10)]);

        Transaksi::create([
            'user_id' => $recentCustomer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-REC'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->subDays(3)->toDateString(),
            'total_harga' => 600000,
            'status_pesanan' => 'selesai',
            'waktu_pesan' => now()->subDays(6),
            'waktu_selesai' => now()->subDays(3),
        ]);

        $this->artisan('mazseh:purge-expired-documents')->assertSuccessful();

        Storage::disk('local')->assertExists($activeKtp);
        Storage::disk('local')->assertExists($activeSim);
        Storage::disk('local')->assertExists($refundKtp);
        Storage::disk('local')->assertExists($recentKtp);

        $this->assertSame($activeKtp, $activeDoc->fresh()->file_ktp);
        $this->assertSame($refundKtp, $refundDoc->fresh()->file_ktp);
        $this->assertSame($recentKtp, $recentDoc->fresh()->file_ktp);
        $this->assertNull($activeDoc->fresh()->files_purged_at);
        $this->assertNull($refundDoc->fresh()->files_purged_at);
        $this->assertNull($recentDoc->fresh()->files_purged_at);
    }

    /**
     * Auto-purge 7 hari menerapkan Opsi B Hybrid untuk dokumen disetujui, mereset dokumen belum disetujui ke belum_upload, dan mendukung dry-run.
     */
    public function test_auto_purge_7_hari_opsi_b_hybrid_dan_reset_dokumen_belum_disetujui(): void
    {
        Storage::fake('local');

        $car = $this->createCar();

        // Pelanggan A: disetujui, transaksi selesai 8 hari lalu -> file dihapus, status tetap disetujui
        $customerA = User::factory()->create(['role' => 'pelanggan']);
        $ktpA = 'documents/cust-a-ktp.enc';
        $simA = 'documents/cust-a-sim.enc';
        Storage::disk('local')->put($ktpA, 'MAZSEH_ENC_V1:dummy-a-ktp');
        Storage::disk('local')->put($simA, 'MAZSEH_ENC_V1:dummy-a-sim');

        $docA = DocumentPelanggan::create([
            'user_id' => $customerA->id,
            'file_ktp' => $ktpA,
            'file_sim' => $simA,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(12),
        ]);
        DB::table('document_pelanggan')
            ->where('id_dokumen', $docA->id_dokumen)
            ->update(['updated_at' => now()->subDays(10)]);

        Transaksi::create([
            'user_id' => $customerA->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-HYB'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->subDays(8)->toDateString(),
            'total_harga' => 600000,
            'status_pesanan' => 'selesai',
            'waktu_pesan' => now()->subDays(11),
            'waktu_selesai' => now()->subDays(8),
        ]);

        // Pelanggan B: menunggu_validasi, belum pernah transaksi, updated_at 8 hari lalu -> file dihapus, status menjadi belum_upload
        $customerB = User::factory()->create(['role' => 'pelanggan']);
        $ktpB = 'documents/cust-b-ktp.enc';
        $simB = 'documents/cust-b-sim.enc';
        Storage::disk('local')->put($ktpB, 'MAZSEH_ENC_V1:dummy-b-ktp');
        Storage::disk('local')->put($simB, 'MAZSEH_ENC_V1:dummy-b-sim');

        $docB = DocumentPelanggan::create([
            'user_id' => $customerB->id,
            'file_ktp' => $ktpB,
            'file_sim' => $simB,
            'status_verifikasi' => 'menunggu_validasi',
        ]);
        DB::table('document_pelanggan')
            ->where('id_dokumen', $docB->id_dokumen)
            ->update(['updated_at' => now()->subDays(8)]);

        // 1. Uji --dry-run terlebih dahulu -> tidak ada file terhapus dan DB tidak berubah
        $this->artisan('mazseh:purge-expired-documents', ['--dry-run' => true])->assertSuccessful();

        Storage::disk('local')->assertExists($ktpA);
        Storage::disk('local')->assertExists($simA);
        Storage::disk('local')->assertExists($ktpB);
        Storage::disk('local')->assertExists($simB);
        $this->assertSame($ktpA, $docA->fresh()->file_ktp);
        $this->assertNull($docA->fresh()->files_purged_at);
        $this->assertSame('menunggu_validasi', $docB->fresh()->status_verifikasi);

        // 2. Jalankan purge sesungguhnya
        $this->artisan('mazseh:purge-expired-documents')->assertSuccessful();

        Storage::disk('local')->assertMissing($ktpA);
        Storage::disk('local')->assertMissing($simA);
        Storage::disk('local')->assertMissing($ktpB);
        Storage::disk('local')->assertMissing($simB);

        $docA->refresh();
        $this->assertNull($docA->file_ktp);
        $this->assertNull($docA->file_sim);
        $this->assertNotNull($docA->files_purged_at);
        $this->assertSame('disetujui', $docA->status_verifikasi);
        $this->assertNotNull($docA->verified_at);
        $this->assertTrue($docA->isVerifiedWithPurgedFiles());

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'SYSTEM_MAINTENANCE')
                ->where('keterangan', 'like', "%{$customerA->email}%")
                ->exists()
        );

        $docB->refresh();
        $this->assertNull($docB->file_ktp);
        $this->assertNull($docB->file_sim);
        $this->assertNotNull($docB->files_purged_at);
        $this->assertSame('belum_upload', $docB->status_verifikasi);

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'SYSTEM_MAINTENANCE')
                ->where('keterangan', 'like', "%{$customerB->email}%")
                ->exists()
        );
    }

    /**
     * Kasir dapat meminta upload ulang dokumen yang sudah disetujui, sedangkan pelanggan biasa ditolak 403.
     */
    public function test_kasir_dapat_meminta_upload_ulang_dokumen_yang_sudah_disetujui(): void
    {
        Storage::fake('local');

        $kasir = User::factory()->create(['role' => 'kasir']);
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $ktpPath = 'documents/reupload-ktp.enc';
        Storage::disk('local')->put($ktpPath, 'MAZSEH_ENC_V1:dummy');

        $dokumen = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => $ktpPath,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(5),
            'verified_by' => $kasir->id,
        ]);

        // Pelanggan biasa ditolak 403
        $this->actingAs($customer)
            ->post(route('kasir.dokumen.request-reupload', $dokumen->id_dokumen), [
                'catatan_verifikasi' => 'Coba reset sendiri',
            ])
            ->assertForbidden();

        // Alasan wajib diisi
        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.request-reupload', $dokumen->id_dokumen), [
                'catatan_verifikasi' => '',
            ])
            ->assertSessionHasErrors('catatan_verifikasi');

        // Kasir meminta upload ulang dengan alasan valid
        $alasan = 'Masa berlaku SIM lama telah habis, mohon unggah ulang SIM terbaru.';
        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.request-reupload', $dokumen->id_dokumen), [
                'catatan_verifikasi' => $alasan,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $dokumen->refresh();
        $this->assertSame('belum_upload', $dokumen->status_verifikasi);
        $this->assertNull($dokumen->verified_at);
        $this->assertNull($dokumen->verified_by);
        $this->assertNull($dokumen->file_ktp);
        $this->assertNull($dokumen->file_sim);
        $this->assertNull($dokumen->files_purged_at);
        $this->assertSame($alasan, $dokumen->catatan_verifikasi);
        Storage::disk('local')->assertMissing($ktpPath);

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'UPDATE')
                ->where('user_id', $kasir->id)
                ->where('keterangan', 'like', "%upload ulang%{$customer->email}%")
                ->exists()
        );
    }

    /**
     * Tampilan privasi, validasi guard persetujuan tanpa file, dan badge audit log aksi baru bekerja sesuai aturan.
     */
    public function test_tampilan_privasi_guard_verifikasi_tanpa_berkas_dan_filter_audit_log_baru(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $car = $this->createCar();

        // 1. Dokumen disetujui yang file fisiknya sudah dihapus demi privasi -> notice tampil di profil, checkout, kasir, dan admin
        $purgedDoc = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => null,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(10),
            'verified_by' => $kasir->id,
            'files_purged_at' => now()->subDay(),
        ]);

        $this->actingAs($customer)->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('dienkripsi AES-256')
            ->assertSee('dihapus otomatis demi privasi');

        $start = now()->addDays(20)->toDateString();
        $end = now()->addDays(22)->toDateString();

        $this->actingAs($customer)->get(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->assertOk()
            ->assertSee('foto telah dihapus otomatis demi privasi');

        $this->actingAs($kasir)->get(route('kasir.dokumen.index', ['q' => $customer->email]))
            ->assertOk()
            ->assertSee('Foto telah dihapus otomatis demi privasi')
            ->assertSee('Minta Upload Ulang');

        $this->actingAs($admin)->get(route('admin.users.index', ['q' => $customer->email]))
            ->assertOk()
            ->assertSee('Foto dihapus otomatis demi privasi');

        // 2. Kasir tidak boleh menyetujui dokumen yang belum punya berkas dan belum pernah disetujui
        $emptyCustomer = User::factory()->create(['role' => 'pelanggan']);
        $emptyDoc = DocumentPelanggan::create([
            'user_id' => $emptyCustomer->id,
            'file_ktp' => null,
            'file_sim' => null,
            'status_verifikasi' => 'belum_upload',
        ]);

        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.verify', $emptyDoc->id_dokumen), [
                'status_verifikasi' => 'disetujui',
            ])
            ->assertSessionHasErrors('status_verifikasi');

        $this->assertSame('belum_upload', $emptyDoc->fresh()->status_verifikasi);

        // 3. Badge audit log VIEW_DOCUMENT dan SYSTEM_MAINTENANCE berwarna blue & bisa difilter di admin/logs
        $viewLog = LogActivity::create([
            'user_id' => $kasir->id,
            'tabel_terdampak' => 'document_pelanggan',
            'jenis_aksi' => 'VIEW_DOCUMENT',
            'keterangan' => "Staf {$kasir->email} membuka foto KTP milik {$customer->email}.",
            'ip_address' => '127.0.0.1',
            'waktu_kejadian' => now(),
        ]);

        $maintLog = LogActivity::create([
            'user_id' => null,
            'tabel_terdampak' => 'document_pelanggan',
            'jenis_aksi' => 'SYSTEM_MAINTENANCE',
            'keterangan' => "Auto-purge foto KTP/SIM pelanggan {$customer->email} (status akhir: disetujui).",
            'ip_address' => null,
            'waktu_kejadian' => now(),
        ]);

        $this->assertSame('blue', $viewLog->action_badge_class);
        $this->assertSame('blue', $maintLog->action_badge_class);

        $this->actingAs($admin)->get(route('admin.logs.index', ['jenis_aksi' => 'VIEW_DOCUMENT']))
            ->assertOk()
            ->assertSee('VIEW_DOCUMENT')
            ->assertSee($customer->email);

        $this->actingAs($admin)->get(route('admin.logs.index', ['jenis_aksi' => 'SYSTEM_MAINTENANCE']))
            ->assertOk()
            ->assertSee('SYSTEM_MAINTENANCE')
            ->assertSee($customer->email);

        $this->assertTrue($purgedDoc->isVerifiedWithPurgedFiles());
    }

    /**
     * Buat gambar JPEG valid yang disisipi segmen APP1 EXIF berisi teks uji untuk memastikan GD menghapus metadata.
     */
    private function makeJpegWithExifMarker(string $secretText): string
    {
        $image = imagecreatetruecolor(4, 4);
        $color = imagecolorallocate($image, 32, 96, 180);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagejpeg($image, null, 90);
        $cleanJpeg = (string) ob_get_clean();
        unset($image);

        $exifPayload = "Exif\x00\x00".$secretText;
        $segmentLength = strlen($exifPayload) + 2;
        $app1Segment = "\xFF\xE1".pack('n', $segmentLength).$exifPayload;

        return substr($cleanJpeg, 0, 2).$app1Segment.substr($cleanJpeg, 2);
    }

    /**
     * Buat unit armada sementara untuk pengujian retensi transaksi.
     */
    private function createCar(): KatalogMobil
    {
        $category = KategoriMobil::create([
            'nama_kategori' => 'Uji Retensi '.Str::upper(Str::random(4)),
        ]);
        $suffix = Str::upper(Str::random(5));

        return KatalogMobil::create([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'R '.$suffix,
            'merk_model' => 'Mobil Retensi '.$suffix,
            'slug' => 'mobil-retensi-'.Str::lower($suffix),
            'harga_sewa' => 300000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 1,
        ]);
    }
}
