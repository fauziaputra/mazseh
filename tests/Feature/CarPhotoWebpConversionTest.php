<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CarPhotoWebpConversionTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Upload PNG transparan beresolusi besar lewat admin.mobil.store otomatis dikonversi ke WebP, diperkecil proporsional, dan menjaga transparansi.
     */
    public function test_upload_png_transparan_via_admin_mobil_otomatis_dikonversi_ke_webp_dan_diresize(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji WebP '.Str::random(4)]);
        $plate = 'AD '.Str::upper(Str::random(5));

        $pngBytes = $this->createTransparentPngBytes(1600, 800);
        $uploadedFile = UploadedFile::fake()->createWithContent('mobil-cutout.png', $pngBytes);

        $this->actingAs($admin)
            ->post(route('admin.mobil.store'), [
                'id_kategori' => $category->id_kategori,
                'plat_nomor' => $plate,
                'merk_model' => 'Toyota Raize Uji',
                'tahun' => 2025,
                'transmisi' => 'Otomatis',
                'jumlah_kursi' => 5,
                'bahan_bakar' => 'Bensin',
                'kota' => 'Klaten',
                'harga_sewa' => 400000,
                'status_ketersediaan' => 'tersedia',
                'foto_mobil' => $uploadedFile,
            ])
            ->assertRedirect(route('admin.mobil.index'))
            ->assertSessionHas('success');

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();

        $this->assertStringStartsWith('/storage/cars/', (string) $car->foto_mobil);
        $this->assertStringEndsWith('.webp', (string) $car->foto_mobil);

        $relativePath = Str::after((string) $car->foto_mobil, '/storage/');
        Storage::disk('public')->assertExists($relativePath);

        $storedBytes = (string) Storage::disk('public')->get($relativePath);
        $info = getimagesizefromstring($storedBytes);

        $this->assertIsArray($info);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(1200, $info[0]);
        $this->assertSame(600, $info[1]);

        $decoded = imagecreatefromstring($storedBytes);
        $this->assertNotFalse($decoded);
        $corner = imagecolorsforindex($decoded, imagecolorat($decoded, 0, 0));
        $this->assertSame(127, $corner['alpha']);
    }

    /**
     * Mengganti foto lewat admin.mobil.update mengonversi JPEG ke WebP serta menghapus file lama, dan hapus unit juga membersihkan file tersimpan.
     */
    public function test_update_dan_hapus_mobil_mengonversi_jpeg_ke_webp_dan_membersihkan_foto_lama(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Replace '.Str::random(4)]);
        $plate = 'AD '.Str::upper(Str::random(5));

        $firstPhoto = UploadedFile::fake()->createWithContent('awal.png', $this->createTransparentPngBytes(600, 400));

        $basePayload = [
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => $plate,
            'merk_model' => 'Honda HR-V Uji',
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 5,
            'bahan_bakar' => 'Bensin',
            'kota' => 'Klaten',
            'harga_sewa' => 550000,
            'status_ketersediaan' => 'tersedia',
        ];

        $this->actingAs($admin)
            ->post(route('admin.mobil.store'), [...$basePayload, 'foto_mobil' => $firstPhoto])
            ->assertRedirect(route('admin.mobil.index'));

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();
        $firstRelativePath = Str::after((string) $car->foto_mobil, '/storage/');
        Storage::disk('public')->assertExists($firstRelativePath);

        $secondPhoto = UploadedFile::fake()->createWithContent('baru.jpg', $this->createJpegBytes(800, 500));

        $this->actingAs($admin)
            ->put(route('admin.mobil.update', $car->id_mobil), [
                ...$basePayload,
                'slug' => $car->slug,
                'versi' => 0,
                'foto_mobil' => $secondPhoto,
            ])
            ->assertRedirect(route('admin.mobil.index'));

        $car->refresh();
        $secondRelativePath = Str::after((string) $car->foto_mobil, '/storage/');

        $this->assertStringEndsWith('.webp', (string) $car->foto_mobil);
        $this->assertNotSame($firstRelativePath, $secondRelativePath);
        Storage::disk('public')->assertMissing($firstRelativePath);
        Storage::disk('public')->assertExists($secondRelativePath);

        $info = getimagesizefromstring((string) Storage::disk('public')->get($secondRelativePath));
        $this->assertIsArray($info);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(800, $info[0]);
        $this->assertSame(500, $info[1]);

        $this->actingAs($admin)
            ->delete(route('admin.mobil.destroy', $car->id_mobil))
            ->assertRedirect()
            ->assertSessionHas('success');

        Storage::disk('public')->assertMissing($secondRelativePath);
    }

    /**
     * Upload foto melalui rute admin.cars (CarController) juga otomatis dikonversi ke WebP dan menghapus foto lama saat diperbarui.
     */
    public function test_upload_dan_update_foto_via_admin_cars_otomatis_dikonversi_ke_webp(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Armada '.Str::random(4)]);
        $plate = 'AB '.Str::upper(Str::random(5));

        $payload = [
            'merk_model' => 'Suzuki Ertiga Uji',
            'plat_nomor' => $plate,
            'id_kategori' => $category->id_kategori,
            'harga_sewa' => 350000,
            'status_ketersediaan' => 'tersedia',
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Hybrid',
            'kota' => 'Klaten',
            'fitur' => 'AC kabin, Audio & USB',
        ];

        $this->actingAs($admin)
            ->post(route('admin.cars.store'), [
                ...$payload,
                'foto' => UploadedFile::fake()->createWithContent('ertiga.png', $this->createTransparentPngBytes(700, 450)),
            ])
            ->assertRedirect(route('admin.cars.index'));

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();
        $oldRelativePath = Str::after((string) $car->foto_mobil, '/storage/');

        $this->assertStringStartsWith('/storage/cars/', (string) $car->foto_mobil);
        $this->assertStringEndsWith('.webp', (string) $car->foto_mobil);
        Storage::disk('public')->assertExists($oldRelativePath);

        $this->actingAs($admin)
            ->put(route('admin.cars.update', $car->id_mobil), [
                ...$payload,
                'foto' => UploadedFile::fake()->createWithContent('ertiga-baru.jpg', $this->createJpegBytes(900, 600)),
            ])
            ->assertRedirect(route('admin.cars.index'));

        $car->refresh();
        $newRelativePath = Str::after((string) $car->foto_mobil, '/storage/');

        $this->assertStringEndsWith('.webp', (string) $car->foto_mobil);
        Storage::disk('public')->assertMissing($oldRelativePath);
        Storage::disk('public')->assertExists($newRelativePath);

        $info = getimagesizefromstring((string) Storage::disk('public')->get($newRelativePath));
        $this->assertIsArray($info);
        $this->assertSame('image/webp', $info['mime']);
    }

    /**
     * Unit baru tanpa upload foto memakai fallback aset WebP dan seluruh aset mobil bawaan tersedia dalam format WebP valid.
     */
    public function test_aset_seeder_dan_fallback_foto_mobil_menggunakan_webp_valid(): void
    {
        foreach (['agya', 'alphard', 'avanza', 'camry', 'fortuner', 'zenix'] as $slug) {
            $path = public_path("assets/{$slug}.webp");
            $this->assertFileExists($path);

            $info = getimagesize($path);
            $this->assertIsArray($info);
            $this->assertSame('image/webp', $info['mime']);
        }

        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Fallback '.Str::random(4)]);
        $plate = 'H '.Str::upper(Str::random(5));

        $this->actingAs($admin)
            ->post(route('admin.mobil.store'), [
                'id_kategori' => $category->id_kategori,
                'plat_nomor' => $plate,
                'merk_model' => 'Toyota Veloz Fallback',
                'tahun' => 2025,
                'transmisi' => 'Otomatis',
                'jumlah_kursi' => 7,
                'bahan_bakar' => 'Bensin',
                'kota' => 'Klaten',
                'harga_sewa' => 380000,
                'status_ketersediaan' => 'tersedia',
            ])
            ->assertRedirect(route('admin.mobil.index'));

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();
        $this->assertSame('/assets/avanza.webp', $car->foto_mobil);
    }

    /**
     * Buat berkas PNG transparan valid di memori untuk pengujian konversi WebP.
     */
    private function createTransparentPngBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, $width, $height, $transparent);

        $solid = imagecolorallocatealpha($image, 30, 64, 175, 0);
        imagefilledrectangle($image, (int) ($width / 4), (int) ($height / 4), (int) ($width * 3 / 4), (int) ($height * 3 / 4), $solid);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        unset($image);

        return $bytes;
    }

    /**
     * Buat berkas JPEG valid di memori untuk pengujian konversi WebP.
     */
    private function createJpegBytes(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $fill = imagecolorallocate($image, 15, 23, 42);
        imagefilledrectangle($image, 0, 0, $width, $height, $fill);

        ob_start();
        imagejpeg($image, null, 90);
        $bytes = (string) ob_get_clean();
        unset($image);

        return $bytes;
    }
}
