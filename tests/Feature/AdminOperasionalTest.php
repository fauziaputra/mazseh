<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\LogActivity;
use App\Models\Pembayaran;
use App\Models\Pemeliharaan;
use App\Models\SesiChatAi;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminOperasionalTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Gambar PNG 1x1 valid agar lolos validasi `image` tanpa ekstensi GD.
     */
    private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Tamu diarahkan ke login; kasir dan pelanggan mendapat HTTP 403 di seluruh endpoint panel admin.
     */
    public function test_tamu_kasir_dan_pelanggan_ditolak_mengakses_seluruh_endpoint_panel_admin(): void
    {
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Akses '.Str::random(4)]);
        $car = $this->createCar($category);
        $maintenance = Pemeliharaan::create([
            'id_mobil' => $car->id_mobil,
            'tanggal_masuk' => '2026-12-01',
            'jenis_perawatan' => 'Cek Rem',
            'total_biaya' => 150000,
        ]);
        $targetUser = User::factory()->create(['role' => 'pelanggan']);

        $getRoutes = [
            route('admin.dashboard'),
            route('admin.kategori.index'),
            route('admin.mobil.index'),
            route('admin.mobil.create'),
            route('admin.mobil.edit', $car->id_mobil),
            route('admin.pemeliharaan.index'),
            route('admin.users.index'),
            route('admin.users.create'),
            route('admin.users.edit', $targetUser->id),
            route('admin.laporan.index'),
            route('admin.laporan.export-csv'),
            route('admin.laporan.print'),
            route('admin.logs.index'),
            route('admin.chat-ai.index'),
        ];

        foreach ($getRoutes as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach (['kasir', 'pelanggan'] as $role) {
            $nonAdmin = User::factory()->create(['role' => $role]);

            foreach ($getRoutes as $url) {
                $this->actingAs($nonAdmin)->get($url)->assertForbidden();
            }

            $this->actingAs($nonAdmin)->post(route('admin.kategori.store'), ['nama_kategori' => 'Baru'])->assertForbidden();
            $this->actingAs($nonAdmin)->put(route('admin.kategori.update', $category->id_kategori), ['nama_kategori' => 'Ubah'])->assertForbidden();
            $this->actingAs($nonAdmin)->delete(route('admin.kategori.destroy', $category->id_kategori))->assertForbidden();

            $this->actingAs($nonAdmin)->post(route('admin.mobil.store'), [])->assertForbidden();
            $this->actingAs($nonAdmin)->put(route('admin.mobil.update', $car->id_mobil), [])->assertForbidden();
            $this->actingAs($nonAdmin)->delete(route('admin.mobil.destroy', $car->id_mobil))->assertForbidden();

            $this->actingAs($nonAdmin)->post(route('admin.pemeliharaan.store'), [])->assertForbidden();
            $this->actingAs($nonAdmin)->put(route('admin.pemeliharaan.complete', $maintenance->id_pemeliharaan), [])->assertForbidden();
            $this->actingAs($nonAdmin)->delete(route('admin.pemeliharaan.destroy', $maintenance->id_pemeliharaan))->assertForbidden();

            $this->actingAs($nonAdmin)->post(route('admin.users.store'), [])->assertForbidden();
            $this->actingAs($nonAdmin)->put(route('admin.users.update', $targetUser->id), [])->assertForbidden();
            $this->actingAs($nonAdmin)->delete(route('admin.users.destroy', $targetUser->id))->assertForbidden();
        }
    }

    /**
     * Admin dapat membuka seluruh halaman panel admin beserta kontrak datanya serta mengakses panel kasir.
     */
    public function test_admin_dapat_mengakses_seluruh_halaman_panel_admin_dan_kasir(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji View '.Str::random(4)]);
        $car = $this->createCar($category);
        $targetUser = User::factory()->create(['role' => 'pelanggan']);

        $dashboard = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $dashboard->assertViewHasAll([
            'financial',
            'fleetStats',
            'pendingQueues',
            'recentTransactions',
            'recentLogs',
        ]);

        $this->assertArrayHasKey('total', $dashboard->viewData('fleetStats'));
        $this->assertArrayHasKey('tersedia', $dashboard->viewData('fleetStats'));
        $this->assertArrayHasKey('disewakan', $dashboard->viewData('fleetStats'));
        $this->assertArrayHasKey('maintenance', $dashboard->viewData('fleetStats'));
        $this->assertArrayHasKey('pembayaran_pending', $dashboard->viewData('pendingQueues'));
        $this->assertArrayHasKey('dokumen_pending', $dashboard->viewData('pendingQueues'));
        $this->assertArrayHasKey('refund_pending', $dashboard->viewData('pendingQueues'));

        $this->actingAs($admin)->get(route('admin.kategori.index'))->assertOk()->assertViewHas('categories');
        $this->actingAs($admin)->get(route('admin.mobil.index'))->assertOk()->assertViewHasAll(['cars', 'categories']);
        $this->actingAs($admin)->get(route('admin.mobil.create'))->assertOk()->assertViewHas('categories');
        $this->actingAs($admin)->get(route('admin.mobil.edit', $car->id_mobil))->assertOk()->assertViewHasAll(['car', 'categories']);
        $this->actingAs($admin)->get(route('admin.pemeliharaan.index'))->assertOk()->assertViewHasAll(['pemeliharaanList', 'cars']);
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertViewHas('users');
        $this->actingAs($admin)->get(route('admin.users.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users.edit', $targetUser->id))->assertOk()->assertViewHas('user');
        $this->actingAs($admin)->get(route('admin.laporan.index'))->assertOk()->assertViewHasAll(['summary', 'transactions', 'maintenanceRecords', 'startDate', 'endDate']);
        $this->actingAs($admin)->get(route('admin.laporan.print'))->assertOk()->assertViewHasAll(['summary', 'transactions', 'maintenanceRecords', 'startDate', 'endDate']);
        $this->actingAs($admin)->get(route('admin.logs.index'))->assertOk()->assertViewHas('logs');
        $this->actingAs($admin)->get(route('admin.chat-ai.index'))->assertOk()->assertViewHasAll(['chatSessions', 'stats']);

        // Admin juga memiliki akses penuh ke rute panel kasir
        foreach (['kasir.dashboard', 'kasir.pembayaran.index', 'kasir.transaksi.index', 'kasir.refund.index', 'kasir.dokumen.index'] as $kasirRoute) {
            $this->actingAs($admin)->get(route($kasirRoute))->assertOk();
        }
    }

    /**
     * Admin dapat melakukan CRUD kategori mobil dan kategori yang masih digunakan armada terlindungi dari penghapusan.
     */
    public function test_admin_dapat_crud_kategori_mobil_dan_proteksi_kategori_terpakai(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $namaBaru = 'Elektrik '.Str::upper(Str::random(4));

        $this->actingAs($admin)
            ->post(route('admin.kategori.store'), ['nama_kategori' => $namaBaru])
            ->assertRedirect()
            ->assertSessionHas('success');

        $kategori = KategoriMobil::where('nama_kategori', $namaBaru)->firstOrFail();

        // Duplikat nama kategori ditolak
        $this->actingAs($admin)
            ->post(route('admin.kategori.store'), ['nama_kategori' => $namaBaru])
            ->assertSessionHasErrors('nama_kategori');

        // Perbarui nama kategori
        $namaUpdate = 'EV Premium '.Str::upper(Str::random(4));
        $this->actingAs($admin)
            ->put(route('admin.kategori.update', $kategori->id_kategori), ['nama_kategori' => $namaUpdate])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($namaUpdate, $kategori->fresh()->nama_kategori);

        // Pasang unit armada ke kategori ini -> penghapusan harus ditolak
        $car = $this->createCar($kategori);

        $this->actingAs($admin)
            ->delete(route('admin.kategori.destroy', $kategori->id_kategori))
            ->assertRedirect()
            ->assertSessionHas('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh unit armada.');

        $this->assertDatabaseHas('kategori_mobil', ['id_kategori' => $kategori->id_kategori]);

        // Lepas/hapus armada, lalu kategori berhasil dihapus
        $car->delete();

        $this->actingAs($admin)
            ->delete(route('admin.kategori.destroy', $kategori->id_kategori))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('kategori_mobil', ['id_kategori' => $kategori->id_kategori]);
        $this->assertTrue(LogActivity::where('user_id', $admin->id)->where('tabel_terdampak', 'kategori_mobil')->where('jenis_aksi', 'DELETE')->exists());
    }

    /**
     * Admin dapat melakukan CRUD katalog armada, upload foto, Optimistic Locking versi, serta proteksi transaksi aktif.
     */
    public function test_admin_dapat_crud_katalog_mobil_optimistic_locking_dan_proteksi_transaksi_aktif(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Armada '.Str::random(4)]);
        $plate = 'AD '.Str::upper(Str::random(5));

        $fakePhoto = UploadedFile::fake()->createWithContent('unit.png', base64_decode(self::TINY_PNG));

        $payload = [
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => $plate,
            'merk_model' => 'Honda BR-V Uji',
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Bensin',
            'kota' => 'Klaten',
            'harga_sewa' => 450000,
            'status_ketersediaan' => 'tersedia',
            'label' => 'Keluarga modern',
            'deskripsi' => 'Unit uji coba untuk CRUD panel admin.',
            'fitur' => 'AC kabin, Audio & USB, Kamera mundur',
            'foto_mobil' => $fakePhoto,
        ];

        $this->actingAs($admin)
            ->post(route('admin.mobil.store'), $payload)
            ->assertRedirect(route('admin.mobil.index'))
            ->assertSessionHas('success');

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();
        $this->assertSame(0, $car->versi);
        $this->assertSame(['AC kabin', 'Audio & USB', 'Kamera mundur'], $car->fitur);
        $this->assertNotEmpty($car->slug);
        $this->assertStringStartsWith('/storage/cars/', (string) $car->foto_mobil);

        // Filter daftar armada
        $this->actingAs($admin)->get(route('admin.mobil.index', [
            'status' => 'tersedia',
            'id_kategori' => $category->id_kategori,
            'q' => $plate,
        ]))
            ->assertOk()
            ->assertSee('Honda BR-V Uji');

        // Update dengan versi cocok -> sukses dan versi naik menjadi 1
        $updatePayload = [
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => $plate,
            'merk_model' => 'Honda BR-V Facelift',
            'slug' => $car->slug,
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Hybrid',
            'kota' => 'Solo',
            'harga_sewa' => 500000,
            'status_ketersediaan' => 'tersedia',
            'fitur' => ['AC kabin', 'Apple CarPlay'],
            'versi' => 0,
        ];

        $this->actingAs($admin)
            ->put(route('admin.mobil.update', $car->id_mobil), $updatePayload)
            ->assertRedirect(route('admin.mobil.index'))
            ->assertSessionHas('success');

        $car->refresh();
        $this->assertSame(1, $car->versi);
        $this->assertSame('Honda BR-V Facelift', $car->merk_model);
        $this->assertSame(['AC kabin', 'Apple CarPlay'], $car->fitur);

        // Update dengan versi usang (0 padahal di DB sudah 1) -> ditolak Optimistic Locking
        $this->actingAs($admin)
            ->put(route('admin.mobil.update', $car->id_mobil), [
                ...$updatePayload,
                'merk_model' => 'Seharusnya Ditolak',
                'versi' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Data mobil ini telah diubah oleh pengguna/transaksi lain. Silakan muat ulang halaman dan coba lagi.');

        $this->assertSame('Honda BR-V Facelift', $car->fresh()->merk_model);
        $this->assertSame(1, $car->fresh()->versi);

        // Proteksi hapus jika memiliki transaksi aktif
        $activeOrder = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-ADM'.Str::upper(Str::random(4)),
            'tanggal_mulai' => '2026-12-20',
            'tanggal_selesai' => '2026-12-22',
            'total_harga' => 1000000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH',
            'waktu_pesan' => now(),
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.mobil.destroy', $car->id_mobil))
            ->assertRedirect()
            ->assertSessionHas('error', 'Unit armada tidak dapat dihapus karena masih memiliki transaksi aktif.');

        $this->assertDatabaseHas('katalog_mobil', ['id_mobil' => $car->id_mobil]);

        // Setelah transaksi selesai, unit armada dapat dihapus
        $activeOrder->update(['status_pesanan' => 'selesai']);

        $this->actingAs($admin)
            ->delete(route('admin.mobil.destroy', $car->id_mobil))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('katalog_mobil', ['id_mobil' => $car->id_mobil]);
    }

    /**
     * Admin dapat mencatat, menyelesaikan, memfilter, dan menghapus pemeliharaan dengan sinkronisasi status mobil.
     */
    public function test_admin_dapat_mengelola_pemeliharaan_dan_sinkronisasi_status_armada(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Servis '.Str::random(4)]);
        $car = $this->createCar($category, ['status_ketersediaan' => 'tersedia']);

        // Tambah pemeliharaan aktif (tanpa tanggal_selesai) -> status mobil otomatis maintenance
        $this->actingAs($admin)
            ->post(route('admin.pemeliharaan.store'), [
                'id_mobil' => $car->id_mobil,
                'tanggal_masuk' => '2026-12-01',
                'jenis_perawatan' => 'Servis Rem & Oli',
                'total_biaya' => 600000,
                'keterangan_bengkel' => 'Bengkel Resmi Klaten',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $record = Pemeliharaan::where('id_mobil', $car->id_mobil)->latest('id_pemeliharaan')->firstOrFail();
        $this->assertSame('maintenance', $car->fresh()->status_ketersediaan);

        // Filter aktif menampilkan catatan ini
        $this->actingAs($admin)
            ->get(route('admin.pemeliharaan.index', ['id_mobil' => $car->id_mobil, 'status' => 'aktif']))
            ->assertOk()
            ->assertSee('Servis Rem & Oli');

        // Selesaikan pemeliharaan -> status mobil kembali tersedia
        $this->actingAs($admin)
            ->put(route('admin.pemeliharaan.complete', $record->id_pemeliharaan), [
                'tanggal_selesai' => '2026-12-02',
                'total_biaya' => 650000,
                'keterangan_bengkel' => 'Selesai ganti kampas rem.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $record->refresh();
        $this->assertTrue($record->isCompleted());
        $this->assertSame(650000.0, (float) $record->total_biaya);
        $this->assertSame('tersedia', $car->fresh()->status_ketersediaan);

        // Hapus catatan pemeliharaan aktif baru juga mengembalikan status mobil menjadi tersedia
        $this->actingAs($admin)
            ->post(route('admin.pemeliharaan.store'), [
                'id_mobil' => $car->id_mobil,
                'tanggal_masuk' => '2026-12-03',
                'jenis_perawatan' => 'Spooring Uji Hapus',
                'total_biaya' => 200000,
            ])
            ->assertRedirect();

        $activeRecord = Pemeliharaan::where('id_mobil', $car->id_mobil)->whereNull('tanggal_selesai')->firstOrFail();
        $this->assertSame('maintenance', $car->fresh()->status_ketersediaan);

        $this->actingAs($admin)
            ->delete(route('admin.pemeliharaan.destroy', $activeRecord->id_pemeliharaan))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('pemeliharaan', ['id_pemeliharaan' => $activeRecord->id_pemeliharaan]);
        $this->assertSame('tersedia', $car->fresh()->status_ketersediaan);
    }

    /**
     * Admin dapat mengelola akun pengguna (CRUD) dengan proteksi penurunan role & penghapusan akun sendiri.
     */
    public function test_admin_dapat_crud_user_dan_proteksi_akun_sendiri(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $newEmail = 'kasir-'.Str::lower(Str::random(6)).'@mazseh.test';

        // Buat akun kasir baru
        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Kasir Baru Uji',
                'email' => $newEmail,
                'password' => 'Rahasia123',
                'password_confirmation' => 'Rahasia123',
                'role' => 'kasir',
                'phone' => '081234009988',
                'city' => 'Klaten',
                'address' => 'Jl. Pemuda No. 10',
                'sim_number' => 'SIM-KASIR-01',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $created = User::where('email', $newEmail)->firstOrFail();
        $this->assertSame('kasir', $created->role);
        $this->assertTrue(Hash::check('Rahasia123', $created->password));

        // Filter index pengguna berdasarkan role & pencarian nomor telepon
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['role' => 'kasir', 'q' => '081234009988']))
            ->assertOk()
            ->assertSee('Kasir Baru Uji');

        // Update pengguna tanpa mengganti password -> password lama tetap berlaku
        $this->actingAs($admin)
            ->put(route('admin.users.update', $created->id), [
                'name' => 'Kasir Diperbarui',
                'email' => $newEmail,
                'role' => 'pelanggan',
                'phone' => '081234009988',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $created->refresh();
        $this->assertSame('Kasir Diperbarui', $created->name);
        $this->assertSame('pelanggan', $created->role);
        $this->assertTrue(Hash::check('Rahasia123', $created->password));

        // Proteksi: admin tidak boleh menurunkan role dirinya sendiri
        $this->actingAs($admin)
            ->put(route('admin.users.update', $admin->id), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role' => 'kasir',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', 'Anda tidak dapat menurunkan role akun Admin Anda sendiri.');

        $this->assertSame('admin', $admin->fresh()->role);

        // Proteksi: admin tidak boleh menghapus akunnya sendiri
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin->id))
            ->assertRedirect()
            ->assertSessionHas('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif.');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);

        // Hapus akun pengguna lain -> berhasil
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $created->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    /**
     * Admin dapat memfilter laporan keuangan, mencetak laporan tanpa paginasi, dan mengunduh CSV.
     */
    public function test_admin_dapat_mengakses_laporan_filter_export_csv_dan_cetak(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan', 'name' => 'Penyewa Laporan']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Laporan '.Str::random(4)]);
        $car = $this->createCar($category, ['merk_model' => 'Toyota Laporan Uji']);

        $kode = 'MZS-LPR'.Str::upper(Str::random(4));
        $order = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => $kode,
            'tanggal_mulai' => '2036-08-16',
            'tanggal_selesai' => '2036-08-18',
            'total_harga' => 1200000,
            'status_pesanan' => 'selesai',
            'titik_jemput' => 'Pool MAZSEH',
            'waktu_pesan' => '2036-08-15 10:00:00',
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'jumlah_bayar' => 1200000,
            'status_pembayaran' => 'lunas',
            'jumlah_refund' => 100000,
            'status_refund' => 'selesai',
            'metode_pembayaran' => 'Transfer bank',
            'waktu_bayar' => '2036-08-15 11:00:00',
        ]);

        Pemeliharaan::create([
            'id_mobil' => $car->id_mobil,
            'tanggal_masuk' => '2036-08-15',
            'tanggal_selesai' => '2036-08-15',
            'jenis_perawatan' => 'Tune Up Laporan',
            'total_biaya' => 250000,
        ]);

        $params = ['start_date' => '2036-08-01', 'end_date' => '2036-08-31'];

        $indexResponse = $this->actingAs($admin)
            ->get(route('admin.laporan.index', $params))
            ->assertOk()
            ->assertSee($kode)
            ->assertSee('Tune Up Laporan');

        $summary = $indexResponse->viewData('summary');
        $this->assertSame(1200000.0, $summary['pendapatan_kotor']);
        $this->assertSame(100000.0, $summary['total_refund']);
        $this->assertSame(1100000.0, $summary['pendapatan_bersih']);
        $this->assertSame(250000.0, $summary['biaya_pemeliharaan']);
        $this->assertSame(850000.0, $summary['laba_bersih']);

        $this->actingAs($admin)
            ->get(route('admin.laporan.print', $params))
            ->assertOk()
            ->assertSee($kode)
            ->assertSee('Tune Up Laporan');

        $csvResponse = $this->actingAs($admin)
            ->get(route('admin.laporan.export-csv', $params))
            ->assertOk();

        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));
        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Kode Booking', $csvContent);
        $this->assertStringContainsString($kode, $csvContent);
        $this->assertStringContainsString('1100000.00', $csvContent);
    }

    /**
     * Admin dapat memfilter audit log aktivitas dan memantau sesi chat AI beserta statistiknya.
     */
    public function test_admin_dapat_memfilter_audit_log_dan_monitoring_sesi_chat_ai(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);
        $markerLog = 'SQLI-MARKER-'.Str::upper(Str::random(6));

        LogActivity::create([
            'user_id' => $admin->id,
            'tabel_terdampak' => 'users',
            'jenis_aksi' => 'SQLI_ATTEMPT',
            'keterangan' => "Deteksi percobaan {$markerLog}",
            'ip_address' => '198.51.100.77',
            'waktu_kejadian' => now(),
        ]);

        LogActivity::create([
            'user_id' => $admin->id,
            'tabel_terdampak' => 'katalog_mobil',
            'jenis_aksi' => 'INSERT',
            'keterangan' => 'Log katalog biasa tidak cocok',
            'ip_address' => '127.0.0.1',
            'waktu_kejadian' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.logs.index', [
                'jenis_aksi' => 'SQLI_ATTEMPT',
                'tabel' => 'users',
                'q' => '198.51.100.77',
            ]))
            ->assertOk()
            ->assertSee($markerLog)
            ->assertDontSee('Log katalog biasa tidak cocok');

        $chatMarker = 'CHAT-MARKER-'.Str::upper(Str::random(6));

        SesiChatAi::create([
            'user_id' => $pelanggan->id,
            'pesan_pelanggan' => "Butuh bantuan admin {$chatMarker}",
            'balasan_ai' => 'Silakan hubungi WhatsApp resmi MAZSEH.',
            'status_sesi' => 'dialihkan_ke_wa',
            'waktu_sesi' => now(),
        ]);

        SesiChatAi::create([
            'user_id' => $pelanggan->id,
            'pesan_pelanggan' => 'Harga sewa Avanza berapa?',
            'balasan_ai' => 'Tarif Toyota Avanza mulai Rp350.000/hari.',
            'status_sesi' => 'diselesaikan_ai',
            'waktu_sesi' => now(),
        ]);

        $chatResponse = $this->actingAs($admin)
            ->get(route('admin.chat-ai.index', [
                'status_sesi' => 'dialihkan_ke_wa',
                'q' => $chatMarker,
            ]))
            ->assertOk()
            ->assertSee($chatMarker)
            ->assertDontSee('Harga sewa Avanza berapa?');

        $stats = $chatResponse->viewData('stats');
        $this->assertGreaterThanOrEqual(2, $stats['total']);
        $this->assertGreaterThanOrEqual(1, $stats['diselesaikan_ai']);
        $this->assertGreaterThanOrEqual(1, $stats['dialihkan_ke_wa']);
    }

    /**
     * Buat unit armada uji pada kategori tertentu.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createCar(KategoriMobil $category, array $overrides = []): KatalogMobil
    {
        $suffix = Str::upper(Str::random(5));

        return KatalogMobil::create(array_merge([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'AD '.$suffix,
            'merk_model' => 'Unit Admin '.$suffix,
            'slug' => 'unit-admin-'.Str::lower($suffix),
            'tahun' => 2024,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Bensin',
            'kota' => 'Klaten',
            'harga_sewa' => 350000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 0,
        ], $overrides));
    }
}
