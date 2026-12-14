<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\Pemeliharaan;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminFlowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * Memastikan kasir dan pelanggan ditolak (HTTP 403) saat mengakses halaman admin.
     */
    public function test_kasir_dan_pelanggan_ditolak_mengakses_halaman_admin(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $pelanggan = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        $this->actingAs($kasir)
            ->get('/admin')
            ->assertStatus(403);

        $this->actingAs($pelanggan)
            ->get('/admin')
            ->assertStatus(403);
    }

    /**
     * Memastikan login (dengan 2FA TOTP) mengarahkan admin ke dashboard admin dan kasir ke dashboard kasir.
     */
    public function test_login_mengarahkan_admin_dan_kasir_ke_dashboard_masing_masing(): void
    {
        $twoFactor = app(TwoFactorService::class);
        $google2fa = new Google2FA;

        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();
        $adminSecret = $twoFactor->generateTotpSecret();
        $admin->forceFill([
            'two_factor_secret' => $adminSecret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $kasirSecret = $twoFactor->generateTotpSecret();
        $kasir->forceFill([
            'two_factor_secret' => $kasirSecret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->post(route('login.post'), [
            'email' => 'admin@mazseh.demo',
            'password' => 'mazseh123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->post(route('two-factor.challenge.verify'), [
            'code' => $google2fa->getCurrentOtp($adminSecret),
        ])->assertRedirect(route('admin.dashboard'));

        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->post(route('login.post'), [
            'email' => 'kasir@mazseh.demo',
            'password' => 'mazseh123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->post(route('two-factor.challenge.verify'), [
            'code' => $google2fa->getCurrentOtp($kasirSecret),
        ])->assertRedirect(route('kasir.dashboard'));
    }

    /**
     * Memastikan admin dapat melakukan CRUD kategori mobil serta kategori terpakai terlindungi dari penghapusan.
     */
    public function test_admin_dapat_crud_kategori_dan_proteksi_hapus_kategori_terpakai(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.kategori.store'), [
                'nama_kategori' => 'Elektrik',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $elektrik = KategoriMobil::where('nama_kategori', 'Elektrik')->first();
        $this->assertNotNull($elektrik);

        $this->actingAs($admin)
            ->put(route('admin.kategori.update', $elektrik->id_kategori), [
                'nama_kategori' => 'Elektrik EV',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('Elektrik EV', $elektrik->fresh()->nama_kategori);

        $this->actingAs($admin)
            ->delete(route('admin.kategori.destroy', $elektrik->id_kategori))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('kategori_mobil', [
            'id_kategori' => $elektrik->id_kategori,
        ]);

        $mpv = KategoriMobil::where('nama_kategori', 'MPV')->firstOrFail();

        $this->actingAs($admin)
            ->delete(route('admin.kategori.destroy', $mpv->id_kategori))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('kategori_mobil', [
            'id_kategori' => $mpv->id_kategori,
            'nama_kategori' => 'MPV',
        ]);
    }

    /**
     * Memastikan admin dapat CRUD armada mobil dan optimistic locking menolak update dengan versi usang.
     */
    public function test_admin_dapat_crud_mobil_dan_optimistic_locking_menolak_versi_usang(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();
        $suv = KategoriMobil::where('nama_kategori', 'SUV')->firstOrFail();

        $createPayload = [
            'id_kategori' => $suv->id_kategori,
            'plat_nomor' => 'AD 2026 EV',
            'merk_model' => 'Hyundai Ioniq 5',
            'slug' => 'hyundai-ioniq-5',
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 5,
            'bahan_bakar' => 'Listrik',
            'kota' => 'Klaten',
            'harga_sewa' => 1100000,
            'status_ketersediaan' => 'tersedia',
            'label' => 'Kendaraan listrik',
            'deskripsi' => 'Mobil listrik premium untuk perjalanan nyaman.',
            'fitur' => 'AC kabin, Kamera 360, Fast charging',
        ];

        $this->actingAs($admin)
            ->post(route('admin.mobil.store'), $createPayload)
            ->assertRedirect(route('admin.mobil.index'))
            ->assertSessionHas('success');

        $car = KatalogMobil::where('plat_nomor', 'AD 2026 EV')->firstOrFail();
        $this->assertSame(0, $car->versi);

        $updatePayload = [
            ...$createPayload,
            'merk_model' => 'Hyundai Ioniq 5 Signature',
            'harga_sewa' => 1250000,
            'versi' => 0,
        ];

        $this->actingAs($admin)
            ->put(route('admin.mobil.update', $car->id_mobil), $updatePayload)
            ->assertRedirect(route('admin.mobil.index'))
            ->assertSessionHas('success');

        $car->refresh();
        $this->assertSame(1, $car->versi);
        $this->assertSame('Hyundai Ioniq 5 Signature', $car->merk_model);
        $this->assertSame(1250000.0, (float) $car->harga_sewa);

        // Update dengan versi lama (0 padahal di database sudah 1) harus ditolak
        $this->actingAs($admin)
            ->put(route('admin.mobil.update', $car->id_mobil), [
                ...$updatePayload,
                'merk_model' => 'Perubahan Versi Usang',
                'versi' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $car->refresh();
        $this->assertSame(1, $car->versi);
        $this->assertSame('Hyundai Ioniq 5 Signature', $car->merk_model);

        $this->actingAs($admin)
            ->delete(route('admin.mobil.destroy', $car->id_mobil))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('katalog_mobil', [
            'id_mobil' => $car->id_mobil,
        ]);
    }

    /**
     * Memastikan admin dapat mengelola pemeliharaan armada dan status mobil tersinkronisasi otomatis.
     */
    public function test_admin_dapat_mengelola_pemeliharaan_dan_sinkronisasi_status_mobil(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();
        $agya = KatalogMobil::where('slug', 'agya')->firstOrFail();

        $this->assertSame('tersedia', $agya->status_ketersediaan);

        $this->actingAs($admin)
            ->post(route('admin.pemeliharaan.store'), [
                'id_mobil' => $agya->id_mobil,
                'tanggal_masuk' => now()->format('Y-m-d'),
                'tanggal_selesai' => null,
                'jenis_perawatan' => 'Ganti Oli & Tune Up 10.000 KM',
                'total_biaya' => 550000,
                'keterangan_bengkel' => 'Bengkel Resmi Toyota Klaten',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('maintenance', $agya->fresh()->status_ketersediaan);

        $pemeliharaan = Pemeliharaan::where('id_mobil', $agya->id_mobil)
            ->whereNull('tanggal_selesai')
            ->latest('id_pemeliharaan')
            ->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.pemeliharaan.complete', $pemeliharaan->id_pemeliharaan), [
                'tanggal_selesai' => now()->format('Y-m-d'),
                'total_biaya' => 600000,
                'keterangan_bengkel' => 'Selesai servis dan uji jalan normal.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('tersedia', $agya->fresh()->status_ketersediaan);
        $this->assertTrue($pemeliharaan->fresh()->isCompleted());
    }

    /**
     * Memastikan admin dapat mengelola akun pengguna dan tidak dapat menghapus akunnya sendiri.
     */
    public function test_admin_dapat_mengelola_user_dan_tidak_bisa_hapus_diri_sendiri(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Kasir Shift Sore',
                'email' => 'kasir.sore@mazseh.test',
                'password' => 'Rahasia123',
                'password_confirmation' => 'Rahasia123',
                'role' => 'kasir',
                'phone' => '081234567700',
                'city' => 'Klaten',
                'address' => 'Jl. Pemuda No. 88, Klaten',
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success');

        $kasirBaru = User::where('email', 'kasir.sore@mazseh.test')->firstOrFail();
        $this->assertSame('kasir', $kasirBaru->role);

        // Proteksi agar admin tidak dapat menghapus akunnya sendiri
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', [
            'id' => $admin->id,
        ]);

        // Menghapus akun kasir baru harus berhasil
        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $kasirBaru->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', [
            'id' => $kasirBaru->id,
        ]);
    }

    /**
     * Memastikan admin dapat mengakses halaman laporan, export CSV, audit log, dan monitoring chat AI.
     */
    public function test_admin_dapat_mengakses_laporan_export_csv_audit_log_dan_chat_ai(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/laporan')
            ->assertStatus(200);

        $this->actingAs($admin)
            ->get('/admin/laporan/cetak')
            ->assertStatus(200);

        $csvResponse = $this->actingAs($admin)
            ->get('/admin/laporan/export-csv')
            ->assertStatus(200);

        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));

        $this->actingAs($admin)
            ->get('/admin/logs')
            ->assertStatus(200)
            ->assertSee('Inisialisasi katalog 6 unit armada awal MAZSEH.');

        $this->actingAs($admin)
            ->get('/admin/chat-ai')
            ->assertStatus(200);
    }
}
