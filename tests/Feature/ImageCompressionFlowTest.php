<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\DocumentSecurityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ImageCompressionFlowTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Upload bukti pembayaran JPEG beresolusi besar otomatis diresize ke maks 1600px, dikonversi ke WebP, dihapus EXIF-nya, dan disajikan sebagai image/webp.
     */
    public function test_upload_bukti_pembayaran_diresize_dikonversi_ke_webp_dan_strip_exif(): void
    {
        Storage::fake('local');

        $customer = User::factory()->create(['role' => 'pelanggan']);
        $transaksi = $this->createPendingOrder($customer);

        $exifSecret = 'GPS_KLATEN_PROOF_EXIF_TEST_777';
        $jpegWithExif = $this->makeJpegWithExifMarker(2400, 1200, $exifSecret);
        $this->assertStringContainsString($exifSecret, $jpegWithExif);

        $this->actingAs($customer)
            ->post(route('orders.payment.submit', $transaksi->id_transaksi), [
                'metode_pembayaran' => 'Transfer bank',
                'referensi_pembayaran' => 'TRX-WEBP-001',
                'bukti_bayar' => UploadedFile::fake()->createWithContent('struk-transfer.jpg', $jpegWithExif),
            ])
            ->assertRedirect(route('orders.confirmed', $transaksi->id_transaksi))
            ->assertSessionHasNoErrors();

        $pembayaran = Pembayaran::where('id_transaksi', $transaksi->id_transaksi)->firstOrFail();

        $this->assertStringStartsWith('payments/', (string) $pembayaran->bukti_bayar);
        $this->assertStringEndsWith('.webp', (string) $pembayaran->bukti_bayar);
        Storage::disk('local')->assertExists((string) $pembayaran->bukti_bayar);

        $storedBytes = (string) Storage::disk('local')->get((string) $pembayaran->bukti_bayar);
        $this->assertStringNotContainsString($exifSecret, $storedBytes);

        $info = getimagesizefromstring($storedBytes);
        $this->assertIsArray($info);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(1600, $info[0]);
        $this->assertSame(800, $info[1]);

        $response = $this->actingAs($customer)->get(route('files.payment', $pembayaran->id_pembayaran));
        $response->assertOk();
        $this->assertStringContainsString('image/webp', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    /**
     * Upload ulang bukti pembayaran setelah ditolak kasir otomatis menghapus file bukti pembayaran lama di disk privat.
     */
    public function test_upload_ulang_bukti_pembayaran_menghapus_file_lama(): void
    {
        Storage::fake('local');

        $customer = User::factory()->create(['role' => 'pelanggan']);
        $transaksi = $this->createPendingOrder($customer);

        $this->actingAs($customer)
            ->post(route('orders.payment.submit', $transaksi->id_transaksi), [
                'metode_pembayaran' => 'QRIS',
                'bukti_bayar' => UploadedFile::fake()->createWithContent('bukti-awal.jpg', $this->makeJpegWithExifMarker(1000, 800, 'FIRST')),
            ])
            ->assertRedirect(route('orders.confirmed', $transaksi->id_transaksi));

        $pembayaran = Pembayaran::where('id_transaksi', $transaksi->id_transaksi)->firstOrFail();
        $oldPath = (string) $pembayaran->bukti_bayar;
        Storage::disk('local')->assertExists($oldPath);

        $pembayaran->update(['status_pembayaran' => 'gagal']);

        $this->actingAs($customer)
            ->post(route('orders.payment.submit', $transaksi->id_transaksi), [
                'metode_pembayaran' => 'Transfer bank',
                'bukti_bayar' => UploadedFile::fake()->createWithContent('bukti-baru.png', $this->makePngBytes(1000, 800)),
            ])
            ->assertRedirect(route('orders.confirmed', $transaksi->id_transaksi));

        $newPath = (string) $pembayaran->fresh()->bukti_bayar;

        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringEndsWith('.webp', $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    /**
     * Upload KTP dan SIM beresolusi besar otomatis diresize ke maks 1600px, dihapus EXIF-nya, dan dikonversi ke WebP sebelum dienkripsi AES-256.
     */
    public function test_upload_ktp_dan_sim_beresolusi_besar_diresize_dan_dikonversi_ke_webp_sebelum_enkripsi(): void
    {
        Storage::fake('local');

        $customer = User::factory()->create(['role' => 'pelanggan', 'phone' => '081234567890']);
        $exifSecret = 'KTP_EXIF_LOCATION_SECRET_888';

        $this->actingAs($customer)
            ->put(route('profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => '081234567890',
                'file_ktp' => UploadedFile::fake()->createWithContent('ktp-kamera.jpg', $this->makeJpegWithExifMarker(2400, 1600, $exifSecret)),
                'file_sim' => UploadedFile::fake()->createWithContent('sim-scan.png', $this->makePngBytes(2000, 1000)),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $document = $customer->dokumenPelanggan()->firstOrFail();

        $this->assertStringStartsWith(DocumentSecurityService::ENCRYPTION_PREFIX, (string) Storage::disk('local')->get((string) $document->file_ktp));
        $this->assertStringStartsWith(DocumentSecurityService::ENCRYPTION_PREFIX, (string) Storage::disk('local')->get((string) $document->file_sim));

        $ktpResponse = $this->actingAs($customer)->get(route('files.document', [$customer->id, 'ktp']));
        $ktpResponse->assertOk();
        $ktpResponse->assertHeader('Content-Type', 'image/webp');

        $ktpBytes = (string) $ktpResponse->getContent();
        $this->assertStringNotContainsString($exifSecret, $ktpBytes);
        $ktpInfo = getimagesizefromstring($ktpBytes);
        $this->assertIsArray($ktpInfo);
        $this->assertSame('image/webp', $ktpInfo['mime']);
        $this->assertSame(1600, $ktpInfo[0]);
        $this->assertSame(1067, $ktpInfo[1]);

        $simResponse = $this->actingAs($customer)->get(route('files.document', [$customer->id, 'sim']));
        $simResponse->assertOk();
        $simResponse->assertHeader('Content-Type', 'image/webp');

        $simInfo = getimagesizefromstring((string) $simResponse->getContent());
        $this->assertIsArray($simInfo);
        $this->assertSame('image/webp', $simInfo['mime']);
        $this->assertSame(1600, $simInfo[0]);
        $this->assertSame(800, $simInfo[1]);
    }

    /**
     * Seluruh halaman upload foto merender atribut data-compress-image dan menyertakan skrip kompresor client-side di layout.
     */
    public function test_view_upload_foto_merender_atribut_kompresi_client_side(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $transaksi = $this->createPendingOrder($customer);

        $this->actingAs($admin)
            ->get(route('admin.mobil.create'))
            ->assertOk()
            ->assertSee('data-compress-image', false)
            ->assertSee('data-preserve-alpha="true"', false)
            ->assertSee('data-preview-target="#foto_mobil-preview"', false)
            ->assertSee('Mengompresi foto...', false);

        $this->actingAs($admin)
            ->get(route('admin.mobil.edit', $transaksi->id_mobil))
            ->assertOk()
            ->assertSee('data-preview-target="#foto_mobil-preview"', false)
            ->assertSee('data-preview-reset="foto_mobil"', false);

        $this->actingAs($customer)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('data-compress-image', false)
            ->assertSee('Mengompresi foto...', false);

        $this->actingAs($customer)
            ->get(route('orders.payment', $transaksi->id_transaksi))
            ->assertOk()
            ->assertSee('data-compress-image', false)
            ->assertSee('Mengompresi foto...', false);

        $this->actingAs($kasir)
            ->get(route('kasir.transaksi.create'))
            ->assertOk()
            ->assertSee('data-compress-image', false)
            ->assertSee('Mengompresi foto...', false);
    }

    /**
     * Buat transaksi menunggu pembayaran untuk kebutuhan pengujian upload bukti bayar.
     */
    private function createPendingOrder(User $customer): Transaksi
    {
        $category = KategoriMobil::create([
            'nama_kategori' => 'Uji Kompresi '.Str::upper(Str::random(4)),
        ]);
        $suffix = Str::upper(Str::random(5));

        $car = KatalogMobil::create([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'K '.$suffix,
            'merk_model' => 'Mobil Uji Kompresi '.$suffix,
            'slug' => 'mobil-kompresi-'.Str::lower($suffix),
            'harga_sewa' => 350000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 0,
        ]);

        return Transaksi::create([
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-CMP'.$suffix,
            'tanggal_mulai' => now()->addDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(4)->toDateString(),
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 700000,
            'status_pesanan' => 'menunggu_pembayaran',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);
    }

    /**
     * Buat gambar JPEG valid dengan dimensi tertentu yang disisipi segmen APP1 EXIF berisi teks uji.
     */
    private function makeJpegWithExifMarker(int $width, int $height, string $secretText): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 32, 96, 180);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagejpeg($image, null, 85);
        $cleanJpeg = (string) ob_get_clean();
        unset($image);

        $exifPayload = "Exif\x00\x00".$secretText;
        $segmentLength = strlen($exifPayload) + 2;
        $app1Segment = "\xFF\xE1".pack('n', $segmentLength).$exifPayload;

        return substr($cleanJpeg, 0, 2).$app1Segment.substr($cleanJpeg, 2);
    }

    /**
     * Buat gambar PNG valid dengan dimensi tertentu di memori.
     */
    private function makePngBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 15, 118, 110);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        unset($image);

        return $bytes;
    }
}
