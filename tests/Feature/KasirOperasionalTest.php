<?php

namespace Tests\Feature;

use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\LogActivity;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\LaporanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class KasirOperasionalTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Gambar PNG 1x1 valid agar lolos validasi `image` tanpa ekstensi GD.
     */
    private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Tamu diarahkan ke login dan pelanggan mendapat 403 di seluruh endpoint panel kasir.
     */
    public function test_tamu_dan_pelanggan_ditolak_mengakses_endpoint_panel_kasir(): void
    {
        [$pelanggan, $order] = $this->createOrderWithPayment();
        $dokumen = DocumentPelanggan::create([
            'user_id' => $pelanggan->id,
            'file_ktp' => 'documents/ktp.png',
            'file_sim' => 'documents/sim.png',
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        $getRoutes = [
            route('kasir.dashboard'),
            route('kasir.pembayaran.index'),
            route('kasir.transaksi.index'),
            route('kasir.transaksi.create'),
            route('kasir.transaksi.show', $order->id_transaksi),
            route('kasir.transaksi.receipt', $order->id_transaksi),
            route('kasir.refund.index'),
            route('kasir.dokumen.index'),
        ];

        foreach ($getRoutes as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        foreach ($getRoutes as $url) {
            $this->actingAs($pelanggan)->get($url)->assertForbidden();
        }

        $postEndpoints = [
            [route('kasir.pembayaran.verify', $order->pembayaran->id_pembayaran), ['keputusan' => 'terima']],
            [route('kasir.transaksi.store'), []],
            [route('kasir.transaksi.handover', $order->id_transaksi), []],
            [route('kasir.transaksi.return', $order->id_transaksi), []],
            [route('kasir.transaksi.reschedule', $order->id_transaksi), []],
            [route('kasir.transaksi.cancel', $order->id_transaksi), ['alasan_batal' => 'Batal']],
            [route('kasir.refund.process', $order->pembayaran->id_pembayaran), ['jumlah_refund' => 100000]],
            [route('kasir.dokumen.verify', $dokumen->id_dokumen), ['status_verifikasi' => 'disetujui']],
        ];

        foreach ($postEndpoints as [$url, $payload]) {
            $this->actingAs($pelanggan)->post($url, $payload)->assertForbidden();
        }
    }

    /**
     * Kasir dan admin dapat membuka seluruh halaman panel kasir beserta kontrak datanya.
     */
    public function test_kasir_dan_admin_dapat_mengakses_seluruh_halaman_panel_kasir(): void
    {
        [, $order] = $this->createOrderWithPayment();

        foreach (['kasir', 'admin'] as $role) {
            $staff = User::factory()->create(['role' => $role]);

            $dashboard = $this->actingAs($staff)->get(route('kasir.dashboard'))->assertOk();
            $dashboard->assertViewHasAll(['stats', 'pendingPayments', 'activeRentals']);
            $stats = $dashboard->viewData('stats');
            $this->assertArrayHasKey('pembayaran_pending', $stats);
            $this->assertArrayHasKey('dokumen_pending', $stats);
            $this->assertArrayHasKey('refund_pending', $stats);
            $this->assertArrayHasKey('sedang_disewa', $stats);
            $this->assertArrayHasKey('jadwal_ambil_hari_ini', $stats);
            $this->assertArrayHasKey('jadwal_kembali_hari_ini', $stats);

            $this->actingAs($staff)->get(route('kasir.pembayaran.index'))
                ->assertOk()
                ->assertViewHas('pembayaranList');

            $this->actingAs($staff)->get(route('kasir.transaksi.index'))
                ->assertOk()
                ->assertViewHas('transaksiList');

            $this->actingAs($staff)->get(route('kasir.transaksi.create'))
                ->assertOk()
                ->assertViewHasAll(['cars', 'selectedCustomer'])
                ->assertViewMissing('customers');

            $this->actingAs($staff)->get(route('kasir.transaksi.show', $order->id_transaksi))
                ->assertOk()
                ->assertViewHas('order');

            $this->actingAs($staff)->get(route('kasir.transaksi.receipt', $order->id_transaksi))
                ->assertOk()
                ->assertSee('Kuitansi Resmi Pembayaran')
                ->assertSee($order->kode_booking);

            $this->actingAs($staff)->get(route('kasir.refund.index'))
                ->assertOk()
                ->assertViewHas('refundList');

            $this->actingAs($staff)->get(route('kasir.dokumen.index'))
                ->assertOk()
                ->assertViewHas('dokumenList');
        }
    }

    /**
     * Kasir dapat memfilter daftar pembayaran dan memverifikasi pembayaran (terima & tolak).
     */
    public function test_kasir_dapat_filter_dan_verifikasi_pembayaran(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        [, $orderApprove] = $this->createOrderWithPayment();
        [, $orderReject] = $this->createOrderWithPayment();

        $this->actingAs($kasir)->get(route('kasir.pembayaran.index', [
            'status' => 'pending',
            'metode' => 'Transfer bank',
            'q' => $orderApprove->kode_booking,
        ]))
            ->assertOk()
            ->assertSee($orderApprove->kode_booking)
            ->assertDontSee($orderReject->kode_booking);

        $this->actingAs($kasir)->post(route('kasir.pembayaran.verify', $orderApprove->pembayaran->id_pembayaran), [
            'keputusan' => 'tidak_valid',
        ])->assertSessionHasErrors('keputusan');

        $this->actingAs($kasir)->post(route('kasir.pembayaran.verify', $orderApprove->pembayaran->id_pembayaran), [
            'keputusan' => 'terima',
            'catatan' => 'Mutasi rekening cocok',
        ])->assertRedirect()->assertSessionHas('success');

        $orderApprove->refresh();
        $this->assertSame('dikonfirmasi', $orderApprove->status_pesanan);
        $this->assertSame('lunas', $orderApprove->pembayaran->status_pembayaran);
        $this->assertSame($kasir->id, $orderApprove->pembayaran->kasir_id);
        $this->assertSame('Mutasi rekening cocok', $orderApprove->pembayaran->catatan_kasir);
        $this->assertTrue(LogActivity::where('user_id', $kasir->id)->where('tabel_terdampak', 'pembayaran')->exists());

        $this->actingAs($kasir)->post(route('kasir.pembayaran.verify', $orderReject->pembayaran->id_pembayaran), [
            'keputusan' => 'tolak',
            'catatan' => 'Bukti transfer tidak terbaca',
        ])->assertRedirect()->assertSessionHas('success');

        $orderReject->refresh();
        $this->assertSame('menunggu_pembayaran', $orderReject->status_pesanan);
        $this->assertSame('gagal', $orderReject->pembayaran->status_pembayaran);
        $this->assertSame('Bukti transfer tidak terbaca', $orderReject->pembayaran->catatan_kasir);
    }

    /**
     * Kasir dapat membuat transaksi walk-in untuk pelanggan baru (langsung lunas) dan pelanggan terdaftar.
     */
    public function test_kasir_dapat_membuat_transaksi_walk_in_pelanggan_baru_dan_terdaftar(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $car = $this->createCar(['harga_sewa' => 400000, 'versi' => 2]);
        $newEmail = 'walkin-'.Str::lower(Str::random(6)).'@mazseh.test';

        // Validasi menolak input kosong tanpa user_id maupun data pelanggan baru
        $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'id_mobil' => $car->id_mobil,
        ])->assertSessionHasErrors(['customer_name', 'customer_email', 'customer_phone', 'sim_number']);

        // Optimistic locking menolak versi usang
        $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'customer_name' => 'Walk-in Stale',
            'customer_email' => $newEmail,
            'customer_phone' => '081234560000',
            'sim_number' => 'SIM-A-990011',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(2)->toDateString(),
            'end' => now()->addDays(4)->toDateString(),
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Tunai di kasir',
            'langsung_lunas' => 1,
            'versi' => 1,
        ])->assertSessionHasErrors('mobil');

        $this->assertDatabaseMissing('users', ['email' => $newEmail]);

        // Pelanggan baru dengan langsung lunas
        $response = $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'customer_name' => 'Rina Walkin',
            'customer_email' => strtoupper($newEmail),
            'customer_phone' => '081234560001',
            'sim_number' => 'SIM-A-990012',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(2)->toDateString(),
            'end' => now()->addDays(4)->toDateString(),
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Dengan sopir',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Tunai di kasir',
            'referensi_pembayaran' => 'TUNAI-001',
            'langsung_lunas' => 1,
            'catatan' => 'Pelanggan datang langsung ke loket',
            'versi' => 2,
        ]);

        $createdCustomer = User::where('email', $newEmail)->first();
        $this->assertNotNull($createdCustomer);
        $this->assertSame('pelanggan', $createdCustomer->role);
        $this->assertSame('SIM-A-990012', $createdCustomer->sim_number);

        $walkInOrder = Transaksi::with('pembayaran')->where('user_id', $createdCustomer->id)->firstOrFail();
        $response->assertRedirect(route('kasir.transaksi.show', $walkInOrder->id_transaksi));
        $response->assertSessionHas('walkin_credentials');

        /** @var array{name: string, email: string, password: string} $credentials */
        $credentials = session('walkin_credentials');
        $this->assertSame('Rina Walkin', $credentials['name']);
        $this->assertSame($newEmail, $credentials['email']);
        $this->assertSame(12, strlen($credentials['password']));
        $this->assertTrue(Hash::check($credentials['password'], $createdCustomer->password));

        // Password sementara tampil sekali pada halaman detail lalu hilang pada muatan berikutnya
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $walkInOrder->id_transaksi))
            ->assertOk()
            ->assertSee($credentials['password'])
            ->assertSee('Akun Pelanggan Baru Dibuat');

        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $walkInOrder->id_transaksi))
            ->assertOk()
            ->assertDontSee($credentials['password']);

        $this->assertSame('dikonfirmasi', $walkInOrder->status_pesanan);
        $this->assertSame('lunas', $walkInOrder->pembayaran->status_pembayaran);
        $this->assertSame($kasir->id, $walkInOrder->pembayaran->kasir_id);
        $this->assertSame(1200000.0, (float) $walkInOrder->total_harga);
        $this->assertSame(3, $car->fresh()->versi);

        // Pelanggan terdaftar yang belum memiliki sim_number, tanpa langsung lunas
        $existingCustomer = User::factory()->create(['role' => 'pelanggan', 'sim_number' => null]);
        $secondResponse = $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'user_id' => $existingCustomer->id,
            'sim_number' => 'SIM-A-771122',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(10)->toDateString(),
            'end' => now()->addDays(12)->toDateString(),
            'waktu_ambil' => '10:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Transfer bank',
            'langsung_lunas' => 0,
        ]);

        $existingOrder = Transaksi::with('pembayaran')->where('user_id', $existingCustomer->id)->firstOrFail();
        $secondResponse->assertRedirect(route('kasir.transaksi.show', $existingOrder->id_transaksi));
        $secondResponse->assertSessionMissing('walkin_credentials');
        $this->assertSame('SIM-A-771122', $existingCustomer->fresh()->sim_number);
        $this->assertSame('menunggu_pembayaran', $existingOrder->status_pesanan);
        $this->assertSame('pending', $existingOrder->pembayaran->status_pembayaran);
    }

    /**
     * Kasir dapat mengunggah foto KTP & SIM opsional saat walk-in secara privat, auto-approve, dan bersih saat rollback.
     */
    public function test_kasir_dapat_unggah_ktp_dan_sim_saat_walk_in_dengan_penyimpanan_privat(): void
    {
        $localDisk = Storage::fake('local');
        $publicDisk = Storage::fake('public');

        $kasir = User::factory()->create(['role' => 'kasir']);
        $car = $this->createCar(['harga_sewa' => 350000, 'versi' => 4]);
        $pngBytes = base64_decode(self::TINY_PNG);

        // 1. Jika transaksi gagal (versi usang), file yang sempat diunggah ikut dibersihkan
        $staleEmail = 'stale-doc-'.Str::lower(Str::random(6)).'@mazseh.test';
        $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'customer_name' => 'Rollback Doc',
            'customer_email' => $staleEmail,
            'customer_phone' => '081234561111',
            'sim_number' => 'SIM-ROLLBACK-1',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(2)->toDateString(),
            'end' => now()->addDays(4)->toDateString(),
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Tunai di kasir',
            'langsung_lunas' => 1,
            'versi' => 1,
            'file_ktp' => UploadedFile::fake()->createWithContent('ktp.png', $pngBytes),
            'file_sim' => UploadedFile::fake()->createWithContent('sim.png', $pngBytes),
            'verifikasi_dokumen' => 1,
        ])->assertSessionHasErrors('mobil');

        $this->assertSame([], $localDisk->allFiles());
        $this->assertDatabaseMissing('users', ['email' => $staleEmail]);

        // 2. Walk-in dengan KTP + SIM lengkap dan verifikasi_dokumen aktif -> langsung disetujui di disk privat
        $approvedEmail = 'doc-ok-'.Str::lower(Str::random(6)).'@mazseh.test';
        $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'customer_name' => 'Bima Walkin Doc',
            'customer_email' => $approvedEmail,
            'customer_phone' => '081234562222',
            'sim_number' => 'SIM-BIMA-01',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(2)->toDateString(),
            'end' => now()->addDays(4)->toDateString(),
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Tunai di kasir',
            'langsung_lunas' => 1,
            'versi' => 4,
            'file_ktp' => UploadedFile::fake()->createWithContent('ktp-bima.png', $pngBytes),
            'file_sim' => UploadedFile::fake()->createWithContent('sim-bima.png', $pngBytes),
            'verifikasi_dokumen' => 1,
        ])->assertRedirect();

        $approvedCustomer = User::with('dokumenPelanggan')->where('email', $approvedEmail)->firstOrFail();
        $approvedDoc = $approvedCustomer->dokumenPelanggan;
        $this->assertNotNull($approvedDoc);
        $this->assertSame('disetujui', $approvedDoc->status_verifikasi);
        $localDisk->assertExists($approvedDoc->file_ktp);
        $localDisk->assertExists($approvedDoc->file_sim);
        $this->assertSame([], $publicDisk->allFiles());
        $this->actingAs($kasir)->get(route('files.document', [$approvedCustomer->id, 'ktp']))->assertOk();
        $this->actingAs($kasir)->get(route('files.document', [$approvedCustomer->id, 'sim']))->assertOk();

        $approvedOrder = Transaksi::where('user_id', $approvedCustomer->id)->firstOrFail();
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $approvedOrder->id_transaksi))
            ->assertOk()
            ->assertSee('KTP/SIM: Disetujui')
            ->assertDontSee('Pastikan identitas fisik sudah diperiksa');

        // 3. Walk-in dengan KTP + SIM lengkap tanpa auto-approve -> menunggu_validasi & peringatan tampil saat handover
        $pendingEmail = 'doc-wait-'.Str::lower(Str::random(6)).'@mazseh.test';
        $this->actingAs($kasir)->post(route('kasir.transaksi.store'), [
            'customer_name' => 'Sari Walkin Wait',
            'customer_email' => $pendingEmail,
            'customer_phone' => '081234563333',
            'sim_number' => 'SIM-SARI-02',
            'id_mobil' => $car->id_mobil,
            'start' => now()->addDays(8)->toDateString(),
            'end' => now()->addDays(10)->toDateString(),
            'waktu_ambil' => '10:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'metode_pembayaran' => 'Tunai di kasir',
            'langsung_lunas' => 1,
            'file_ktp' => UploadedFile::fake()->createWithContent('ktp-sari.png', $pngBytes),
            'file_sim' => UploadedFile::fake()->createWithContent('sim-sari.png', $pngBytes),
            'verifikasi_dokumen' => 0,
        ])->assertRedirect();

        $pendingCustomer = User::with('dokumenPelanggan')->where('email', $pendingEmail)->firstOrFail();
        $this->assertSame('menunggu_validasi', $pendingCustomer->dokumenPelanggan->status_verifikasi);

        $pendingOrder = Transaksi::where('user_id', $pendingCustomer->id)->firstOrFail();
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $pendingOrder->id_transaksi))
            ->assertOk()
            ->assertSee('Pastikan identitas fisik sudah diperiksa');
    }

    /**
     * Kasir dapat menjalankan siklus serah-terima, pengembalian, pembatalan, dan refund.
     */
    public function test_kasir_dapat_menjalankan_handover_return_cancel_dan_process_refund(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        [, $orderLifecycle] = $this->createOrderWithPayment(statusPesanan: 'dikonfirmasi', statusPembayaran: 'lunas');
        [, $orderCancel] = $this->createOrderWithPayment(statusPesanan: 'dikonfirmasi', statusPembayaran: 'lunas');

        // Filter daftar transaksi
        $this->actingAs($kasir)->get(route('kasir.transaksi.index', [
            'status' => 'dikonfirmasi',
            'q' => $orderLifecycle->kode_booking,
        ]))
            ->assertOk()
            ->assertSee($orderLifecycle->kode_booking)
            ->assertDontSee($orderCancel->kode_booking);

        // Serah-terima unit -> sedang_disewa & mobil disewakan
        $this->actingAs($kasir)->post(route('kasir.transaksi.handover', $orderLifecycle->id_transaksi))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('sedang_disewa', $orderLifecycle->fresh()->status_pesanan);
        $this->assertSame('disewakan', $orderLifecycle->mobil->fresh()->status_ketersediaan);

        // Pengembalian unit -> selesai & mobil tersedia
        $this->actingAs($kasir)->post(route('kasir.transaksi.return', $orderLifecycle->id_transaksi))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('selesai', $orderLifecycle->fresh()->status_pesanan);
        $this->assertSame('tersedia', $orderLifecycle->mobil->fresh()->status_ketersediaan);

        // Pembatalan wajib menyertakan alasan
        $this->actingAs($kasir)->post(route('kasir.transaksi.cancel', $orderCancel->id_transaksi), [])
            ->assertSessionHasErrors('alasan_batal');

        // Pembatalan pesanan lunas memicu status refund menunggu_proses
        $this->actingAs($kasir)->post(route('kasir.transaksi.cancel', $orderCancel->id_transaksi), [
            'alasan_batal' => 'Pelanggan membatalkan perjalanan mendadak.',
        ])->assertRedirect()->assertSessionHas('success');

        $orderCancel->refresh();
        $pembayaranRefund = $orderCancel->pembayaran->fresh();
        $this->assertSame('dibatalkan', $orderCancel->status_pesanan);
        $this->assertSame('menunggu_proses', $pembayaranRefund->status_refund);

        // Daftar refund menampilkan transaksi menunggu_proses
        $this->actingAs($kasir)->get(route('kasir.refund.index', ['status_refund' => 'menunggu_proses']))
            ->assertOk()
            ->assertSee($orderCancel->kode_booking);

        // Nominal refund tidak valid ditolak
        $this->actingAs($kasir)->post(route('kasir.refund.process', $pembayaranRefund->id_pembayaran), [
            'jumlah_refund' => 0,
        ])->assertSessionHasErrors('jumlah_refund');

        // Pencairan refund berhasil
        $this->actingAs($kasir)->post(route('kasir.refund.process', $pembayaranRefund->id_pembayaran), [
            'jumlah_refund' => 500000,
            'catatan' => 'Transfer refund ke rekening BCA pelanggan',
        ])->assertRedirect()->assertSessionHas('success');

        $pembayaranRefund->refresh();
        $this->assertSame('selesai', $pembayaranRefund->status_refund);
        $this->assertSame(500000.0, (float) $pembayaranRefund->jumlah_refund);
        $this->assertSame($kasir->id, $pembayaranRefund->kasir_id);
        $this->assertNotNull($pembayaranRefund->waktu_refund);
        $this->assertSame('[Via Transfer bank] Transfer refund ke rekening BCA pelanggan', $pembayaranRefund->catatan_kasir);
    }

    /**
     * Kasir dapat memfilter dan memverifikasi dokumen KTP & SIM pelanggan serta mencatat log aktivitas.
     */
    public function test_kasir_dapat_memverifikasi_dokumen_pelanggan_dan_mencatat_audit_log(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $customer = User::factory()->create([
            'role' => 'pelanggan',
            'name' => 'Dina Verifikasi '.Str::upper(Str::random(4)),
            'sim_number' => 'SIM-DINA-'.Str::upper(Str::random(5)),
        ]);

        $dokumen = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => 'documents/ktp-dina.png',
            'file_sim' => 'documents/sim-dina.png',
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        $this->actingAs($kasir)->get(route('kasir.dokumen.index', [
            'status' => 'menunggu_validasi',
            'q' => $customer->sim_number,
        ]))
            ->assertOk()
            ->assertSee($customer->name);

        // Penolakan wajib disertai catatan_verifikasi
        $this->actingAs($kasir)->post(route('kasir.dokumen.verify', $dokumen->id_dokumen), [
            'status_verifikasi' => 'ditolak',
            'catatan_verifikasi' => '',
        ])->assertSessionHasErrors('catatan_verifikasi');

        // Tolak dengan catatan
        $this->actingAs($kasir)->post(route('kasir.dokumen.verify', $dokumen->id_dokumen), [
            'status_verifikasi' => 'ditolak',
            'catatan_verifikasi' => 'Foto KTP terpotong.',
        ])->assertRedirect()->assertSessionHas('success');

        $dokumen->refresh();
        $this->assertSame('ditolak', $dokumen->status_verifikasi);
        $this->assertSame('Foto KTP terpotong.', $dokumen->catatan_verifikasi);

        // Setujui dokumen
        $this->actingAs($kasir)->post(route('kasir.dokumen.verify', $dokumen->id_dokumen), [
            'status_verifikasi' => 'disetujui',
            'catatan_verifikasi' => 'Dokumen valid dan jelas.',
        ])->assertRedirect()->assertSessionHas('success');

        $dokumen->refresh();
        $this->assertSame('disetujui', $dokumen->status_verifikasi);
        $this->assertSame('Dokumen valid dan jelas.', $dokumen->catatan_verifikasi);

        $this->assertTrue(
            LogActivity::where('user_id', $kasir->id)
                ->where('tabel_terdampak', 'document_pelanggan')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', "Verifikasi dokumen pelanggan {$customer->name}: disetujui")
                ->exists()
        );
    }

    /**
     * Kasir dapat reschedule durasi tetap (termasuk overlap diri sendiri), menolak bentrok unit lain, status tidak valid, dan pelanggan (403).
     */
    public function test_kasir_dapat_reschedule_durasi_tetap_dan_menolak_bentrok_atau_status_tidak_valid(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200009911']);
        $otherCustomer = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200009912']);
        $car = $this->createCar(['merk_model' => 'Toyota Agya Reschedule', 'harga_sewa' => 250000, 'versi' => 2]);

        $start = now()->addDays(5)->toDateString();
        $end = now()->addDays(8)->toDateString();

        $order = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-RS1'.Str::upper(Str::random(4)),
            'tanggal_mulai' => $start,
            'tanggal_selesai' => $end,
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 750000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => 750000,
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'Transfer bank',
            'referensi_pembayaran' => 'REF-RS1-'.Str::upper(Str::random(4)),
            'waktu_bayar' => now()->subHour(),
            'waktu_verifikasi' => now()->subMinutes(30),
        ]);

        // Pelanggan dilarang mengakses endpoint reschedule kasir (403)
        $this->actingAs($pelanggan)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Coba ubah sendiri',
        ])->assertForbidden();

        // Versi mobil usang ditolak oleh Optimistic Locking
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Uji versi usang',
            'versi' => 1,
        ])->assertSessionHasErrors('mobil');

        // Geser tanggal bertumpuk dengan jadwal dirinya sendiri (durasi tetap 3 hari) -> BERHASIL
        $shiftedStart = now()->addDays(6)->toDateString();
        $shiftedEnd = now()->addDays(9)->toDateString();

        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => $shiftedStart,
            'end' => $shiftedEnd,
            'waktu_ambil' => '11:00',
            'alasan_reschedule' => 'Pelanggan geser keberangkatan 1 hari.',
            'versi' => 2,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $payment = $order->pembayaran->fresh();
        $this->assertSame($shiftedStart, $order->tanggal_mulai->toDateString());
        $this->assertSame($shiftedEnd, $order->tanggal_selesai->toDateString());
        $this->assertSame('11:00', $order->waktu_ambil);
        $this->assertSame(1, $order->reschedule_count);
        $this->assertSame(750000.0, (float) $order->total_harga);
        $this->assertSame(750000.0, (float) $payment->jumlah_bayar);
        $this->assertSame('tidak_ada', $payment->status_refund);
        $this->assertSame(3, $car->fresh()->versi);
        $this->assertStringContainsString('[Reschedule #1', (string) $order->catatan);
        $this->assertStringContainsString('Pelanggan geser keberangkatan 1 hari.', (string) $order->catatan);
        $this->assertTrue(
            LogActivity::where('user_id', $kasir->id)
                ->where('tabel_terdampak', 'transaksi')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', 'like', "%Reschedule pesanan {$order->kode_booking}%")
                ->exists()
        );

        // Buat pesanan pelanggan lain pada mobil yang sama di +12..+15
        Transaksi::create([
            'user_id' => $otherCustomer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-CLASH'.Str::upper(Str::random(3)),
            'tanggal_mulai' => now()->addDays(12)->toDateString(),
            'tanggal_selesai' => now()->addDays(15)->toDateString(),
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 750000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        // Reschedule ke tanggal yang bentrok dengan pelanggan lain -> gagal validasi pada start
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(13)->toDateString(),
            'end' => now()->addDays(16)->toDateString(),
            'waktu_ambil' => '09:00',
            'alasan_reschedule' => 'Coba geser ke tanggal bentrok',
            'versi' => 3,
        ])->assertSessionHasErrors('start');

        // Pesanan berstatus menunggu_pembayaran tidak boleh di-reschedule
        [, $pendingOrder] = $this->createOrderWithPayment(statusPesanan: 'menunggu_pembayaran', statusPembayaran: 'pending');
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $pendingOrder->id_transaksi), [
            'start' => now()->addDays(10)->toDateString(),
            'end' => now()->addDays(12)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Uji pesanan pending',
        ])->assertSessionHasErrors('transaksi');

        // Pesanan berstatus sedang_disewa tidak boleh di-reschedule
        [, $rentedOrder] = $this->createOrderWithPayment(statusPesanan: 'sedang_disewa', statusPembayaran: 'lunas');
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $rentedOrder->id_transaksi), [
            'start' => now()->addDays(10)->toDateString(),
            'end' => now()->addDays(12)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Uji pesanan sedang disewa',
        ])->assertSessionHasErrors('transaksi');
    }

    /**
     * Kasir dapat reschedule kurang hari, memproses refund selisih, memverifikasi laporan bersih, lalu membatalkan penuh hingga sisa refund lunas.
     */
    public function test_kasir_dapat_reschedule_kurang_hari_dan_memproses_refund_selisih_hingga_batal_penuh(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200009922']);
        $car = $this->createCar(['merk_model' => 'Toyota Agya Refund', 'harga_sewa' => 250000, 'versi' => 1]);
        $laporanService = app(LaporanService::class);

        $beforeSummary = $laporanService->getFinancialSummary();

        // Awal: 3 hari x Rp250.000 = Rp750.000 (lunas)
        $order = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-RS2'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->addDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 750000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        $payment = Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => 750000,
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'Transfer bank',
            'referensi_pembayaran' => 'REF-RS2-'.Str::upper(Str::random(4)),
            'waktu_bayar' => now(),
            'waktu_verifikasi' => now(),
        ]);

        // Reschedule jadi 2 hari (Rp500.000) -> kelebihan bayar Rp250.000 masuk antrean refund
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(8)->toDateString(),
            'waktu_ambil' => '09:00',
            'alasan_reschedule' => 'Durasi sewa dipersingkat menjadi 2 hari.',
            'versi' => 1,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $payment->refresh();
        $payment->load('transaksi');

        $this->assertSame(500000.0, (float) $order->total_harga);
        $this->assertSame(750000.0, (float) $payment->jumlah_bayar);
        $this->assertSame('menunggu_proses', $payment->status_refund);
        $this->assertSame(250000.0, $payment->remaining_refundable_amount);
        $this->assertSame('Selisih Reschedule', $payment->refund_reason_label);
        $this->assertFalse($order->canBeRescheduled());

        // Halaman refund menampilkan label Selisih Reschedule dan maks refund Rp250.000
        $this->actingAs($kasir)->get(route('kasir.refund.index', ['status_refund' => 'menunggu_proses']))
            ->assertOk()
            ->assertSee($order->kode_booking)
            ->assertSee('Selisih Reschedule')
            ->assertSee('Maks. refund: Rp250.000');

        // Coba reschedule lagi saat status_refund menunggu_proses -> ditolak
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(7)->toDateString(),
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Coba reschedule saat refund menggantung',
        ])->assertSessionHasErrors('transaksi');

        // Proses refund melebihi selisih (Rp300.000) -> ditolak
        $this->actingAs($kasir)->post(route('kasir.refund.process', $payment->id_pembayaran), [
            'jumlah_refund' => 300000,
            'metode_refund' => 'Transfer bank',
        ])->assertSessionHasErrors('jumlah_refund');

        // Metode refund tidak valid (misal QRIS) -> ditolak
        $this->actingAs($kasir)->post(route('kasir.refund.process', $payment->id_pembayaran), [
            'jumlah_refund' => 250000,
            'metode_refund' => 'QRIS',
        ])->assertSessionHasErrors('metode_refund');

        // Proses refund selisih Rp250.000 via E-Wallet -> selesai tanpa menimpa metode_pembayaran awal
        $this->actingAs($kasir)->post(route('kasir.refund.process', $payment->id_pembayaran), [
            'jumlah_refund' => 250000,
            'metode_refund' => 'E-Wallet',
            'catatan' => 'Refund selisih reschedule 1 hari',
        ])->assertRedirect()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('selesai', $payment->status_refund);
        $this->assertSame('E-Wallet', $payment->metode_refund);
        $this->assertSame('Transfer bank', $payment->metode_pembayaran);
        $this->assertNotNull($payment->waktu_refund);
        $this->assertSame(250000.0, (float) $payment->jumlah_refund);
        $this->assertSame(500000.0, $payment->amount_received);
        $this->assertStringContainsString('Selisih refund reschedule Rp250.000', (string) $payment->catatan_kasir);
        $this->assertStringContainsString('[Via E-Wallet] Refund selisih reschedule 1 hari', (string) $payment->catatan_kasir);
        $this->assertTrue(
            LogActivity::where('user_id', $kasir->id)
                ->where('tabel_terdampak', 'pembayaran')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', 'like', "%via E-Wallet untuk pesanan {$order->kode_booking}%")
                ->exists()
        );

        // LaporanService::getFinancialSummary() -> pendapatan_bersih bertambah tepat Rp500.000
        $afterRescheduleRefundSummary = $laporanService->getFinancialSummary();
        $this->assertSame(
            500000.0,
            round($afterRescheduleRefundSummary['pendapatan_bersih'] - $beforeSummary['pendapatan_bersih'], 2)
        );

        // Batalkan pesanan -> status_refund kembali menunggu_proses dengan sisa hak refund Rp500.000
        $this->actingAs($kasir)->post(route('kasir.transaksi.cancel', $order->id_transaksi), [
            'alasan_batal' => 'Pelanggan batal total setelah reschedule.',
        ])->assertRedirect()->assertSessionHas('success');

        $order->refresh();
        $payment->refresh();
        $payment->load('transaksi');
        $this->assertSame('dibatalkan', $order->status_pesanan);
        $this->assertSame('menunggu_proses', $payment->status_refund);
        $this->assertSame(500000.0, $payment->remaining_refundable_amount);
        $this->assertSame('Pembatalan Pesanan', $payment->refund_reason_label);

        // Sebelum refund ke-2 diproses, refund pertama Rp250.000 yang sudah cair tetap terhitung di amount_received & laporan
        $this->assertSame(500000.0, $payment->amount_received);
        $duringPendingSecondRefundSummary = $laporanService->getFinancialSummary();
        $this->assertSame(
            250000.0,
            round($duringPendingSecondRefundSummary['total_refund'] - $beforeSummary['total_refund'], 2)
        );
        $this->assertSame(
            500000.0,
            round($duringPendingSecondRefundSummary['pendapatan_bersih'] - $beforeSummary['pendapatan_bersih'], 2)
        );

        $this->actingAs($pelanggan)->get(route('orders.receipt', $order->id_transaksi))
            ->assertOk()
            ->assertSee('Rp500.000')
            ->assertDontSee('Rp750.000');

        // Proses sisa refund Rp500.000 via Tunai di kasir -> total jumlah_refund terakumulasi jadi Rp750.000
        $this->actingAs($kasir)->post(route('kasir.refund.process', $payment->id_pembayaran), [
            'jumlah_refund' => 500000,
            'metode_refund' => 'Tunai di kasir',
            'catatan' => 'Refund penuh sisa pembayaran',
        ])->assertRedirect()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('selesai', $payment->status_refund);
        $this->assertSame('Tunai di kasir', $payment->metode_refund);
        $this->assertSame('Transfer bank', $payment->metode_pembayaran);
        $this->assertNotNull($payment->waktu_refund);
        $this->assertSame(750000.0, (float) $payment->jumlah_refund);
        $this->assertSame(0.0, $payment->amount_received);
        $this->assertStringContainsString('[Via E-Wallet] Refund selisih reschedule 1 hari', (string) $payment->catatan_kasir);
        $this->assertStringContainsString('[Via Tunai di kasir] Refund penuh sisa pembayaran', (string) $payment->catatan_kasir);

        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertOk()
            ->assertSee('Metode Refund')
            ->assertSee('Tunai di kasir');

        $this->actingAs($kasir)->get(route('kasir.refund.index', ['status_refund' => 'selesai']))
            ->assertOk()
            ->assertSee('Metode: Tunai di kasir');

        $afterFullRefundSummary = $laporanService->getFinancialSummary();
        $this->assertSame(
            0.0,
            round($afterFullRefundSummary['pendapatan_bersih'] - $beforeSummary['pendapatan_bersih'], 2)
        );
    }

    /**
     * Kasir dapat reschedule tambah hari (wajib konfirmasi selisih), ditolak jika jadwal identik, dan dibatasi maksimal 2 kali.
     */
    public function test_kasir_dapat_reschedule_tambah_hari_dan_batas_maksimal_dua_kali(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200009933']);
        $car = $this->createCar(['merk_model' => 'Toyota Agya Tambah Hari', 'harga_sewa' => 250000, 'versi' => 5]);

        $initialStart = now()->addDays(5)->toDateString();
        $initialEnd = now()->addDays(7)->toDateString();

        // Awal: 2 hari x Rp250.000 = Rp500.000 (lunas)
        $order = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-RS3'.Str::upper(Str::random(4)),
            'tanggal_mulai' => $initialStart,
            'tanggal_selesai' => $initialEnd,
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 500000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => 500000,
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'Tunai di kasir',
            'referensi_pembayaran' => 'REF-RS3-'.Str::upper(Str::random(4)),
            'waktu_bayar' => now()->subHour(),
            'waktu_verifikasi' => now()->subHour(),
        ]);

        // Jadwal & jam sama persis ditolak dan tidak menambah reschedule_count
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => $initialStart,
            'end' => $initialEnd,
            'waktu_ambil' => '09:00',
            'alasan_reschedule' => 'Tidak ada perubahan jadwal',
            'versi' => 5,
        ])->assertSessionHasErrors('start');

        $this->assertSame(0, $order->fresh()->reschedule_count);

        // Reschedule #1 tambah hari (2 -> 4 hari = Rp1.000.000) TANPA konfirmasi_bayar_selisih -> ditolak
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => $initialStart,
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '09:00',
            'alasan_reschedule' => 'Tambah 2 hari sewa',
            'versi' => 5,
        ])->assertSessionHasErrors('konfirmasi_bayar_selisih');

        $this->assertSame(0, $order->fresh()->reschedule_count);

        // Reschedule #1 tambah hari DENGAN konfirmasi_bayar_selisih => 1 -> BERHASIL
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => $initialStart,
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '09:00',
            'alasan_reschedule' => 'Tambah 2 hari sewa dan sudah bayar tunai di kasir.',
            'konfirmasi_bayar_selisih' => 1,
            'versi' => 5,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $payment = $order->pembayaran->fresh();
        $this->assertSame(1000000.0, (float) $order->total_harga);
        $this->assertSame(1000000.0, (float) $payment->jumlah_bayar);
        $this->assertSame(1000000.0, $payment->amount_received);
        $this->assertSame(1, $order->reschedule_count);

        // Reschedule #2 (geser tanggal tetap 4 hari) -> BERHASIL
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(10)->toDateString(),
            'waktu_ambil' => '10:30',
            'alasan_reschedule' => 'Geser jadwal kedua kali.',
            'versi' => 6,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame(2, $order->reschedule_count);
        $this->assertFalse($order->canBeRescheduled());

        // Halaman detail menampilkan pesan batas maksimal 2x tercapai
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertOk()
            ->assertSee('Ubah jadwal digunakan: 2/2 kali')
            ->assertSee('Batas maksimal 2x ubah jadwal');

        // Reschedule #3 -> ditolak karena batas maksimal 2 kali sudah tercapai
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(7)->toDateString(),
            'end' => now()->addDays(11)->toDateString(),
            'waktu_ambil' => '10:30',
            'alasan_reschedule' => 'Coba ubah jadwal ketiga kali.',
            'versi' => 7,
        ])->assertSessionHasErrors('transaksi');

        $this->assertSame(2, $order->fresh()->reschedule_count);

        // Uji peringatan visual < 24 jam pada halaman detail kasir
        $soonPickup = now()->addHours(12);
        $urgentOrder = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-24H'.Str::upper(Str::random(4)),
            'tanggal_mulai' => $soonPickup->toDateString(),
            'tanggal_selesai' => $soonPickup->copy()->addDays(2)->toDateString(),
            'waktu_ambil' => $soonPickup->format('H:i'),
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 500000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Pembayaran::create([
            'id_transaksi' => $urgentOrder->id_transaksi,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => 500000,
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'QRIS',
            'waktu_bayar' => now()->subMinutes(10),
            'waktu_verifikasi' => now()->subMinutes(5),
        ]);

        $this->assertTrue($urgentOrder->isWithinTwentyFourHoursOfPickup());
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $urgentOrder->id_transaksi))
            ->assertOk()
            ->assertSee('jadwal pengambilan kurang dari 24 jam lagi');
    }

    /**
     * Reschedule mengunci tarif harian awal transaksi meskipun harga katalog mobil berubah sebelum reschedule.
     */
    public function test_reschedule_mengunci_tarif_harian_awal_meski_harga_katalog_berubah(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200009944']);
        $car = $this->createCar(['merk_model' => 'Toyota Agya Tarif Kunci', 'harga_sewa' => 250000, 'versi' => 1]);

        // Booking awal: Rp250.000/hari x 3 hari = Rp750.000 (lunas)
        $order = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-LCK'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->addDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(8)->toDateString(),
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 750000,
            'status_pesanan' => 'dikonfirmasi',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'kasir_id' => $kasir->id,
            'jumlah_bayar' => 750000,
            'status_pembayaran' => 'lunas',
            'metode_pembayaran' => 'Transfer bank',
            'referensi_pembayaran' => 'REF-LCK-'.Str::upper(Str::random(4)),
            'waktu_bayar' => now()->subHour(),
            'waktu_verifikasi' => now()->subMinutes(30),
        ]);

        // Admin menaikkan tarif katalog mobil menjadi Rp300.000/hari
        $car->update(['harga_sewa' => 300000]);

        // Halaman detail kasir tetap menampilkan tarif harian terkunci Rp250.000 pada data-daily-rate
        $this->actingAs($kasir)->get(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertOk()
            ->assertSee('data-daily-rate="250000"', false)
            ->assertSee('Rp250.000/hari');

        // Reschedule geser tanggal dengan durasi tetap 3 hari -> total tetap Rp750.000 tanpa perlu konfirmasi_bayar_selisih
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(9)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Geser tanggal durasi tetap setelah perubahan tarif katalog.',
            'versi' => 1,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $payment = $order->pembayaran->fresh();
        $this->assertSame(750000.0, (float) $order->total_harga);
        $this->assertSame(750000.0, (float) $payment->jumlah_bayar);
        $this->assertSame('tidak_ada', $payment->status_refund);
        $this->assertSame(1, $order->reschedule_count);

        // Reschedule tambah 1 hari (jadi 4 hari) tetap menggunakan tarif terkunci Rp250.000/hari -> Rp1.000.000 (bukan Rp1.200.000)
        $this->actingAs($kasir)->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
            'start' => now()->addDays(6)->toDateString(),
            'end' => now()->addDays(10)->toDateString(),
            'waktu_ambil' => '10:00',
            'alasan_reschedule' => 'Tambah 1 hari dengan tarif terkunci.',
            'konfirmasi_bayar_selisih' => 1,
            'versi' => 2,
        ])
            ->assertRedirect(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertSessionHas('success');

        $order->refresh();
        $payment = $order->pembayaran->fresh();
        $this->assertSame(1000000.0, (float) $order->total_harga);
        $this->assertSame(1000000.0, (float) $payment->jumlah_bayar);
        $this->assertSame(2, $order->reschedule_count);
    }

    /**
     * Buat unit armada uji beserta kategorinya.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function createCar(array $overrides = []): KatalogMobil
    {
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Operasional '.Str::random(4)]);
        $suffix = Str::upper(Str::random(5));

        return KatalogMobil::create(array_merge([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'AD '.$suffix,
            'merk_model' => 'Mobil Kasir '.$suffix,
            'slug' => 'mobil-kasir-'.Str::lower($suffix),
            'harga_sewa' => 350000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 0,
        ], $overrides));
    }

    /**
     * Buat pelanggan, unit armada, transaksi, dan pembayaran awal untuk pengujian.
     *
     * @return array{0: User, 1: Transaksi}
     */
    private function createOrderWithPayment(
        string $statusPesanan = 'menunggu_pembayaran',
        string $statusPembayaran = 'pending'
    ): array {
        $customer = User::factory()->create(['role' => 'pelanggan', 'phone' => '081200001111']);
        $car = $this->createCar();
        $suffix = Str::upper(Str::random(5));

        $order = Transaksi::create([
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-K'.$suffix,
            'tanggal_mulai' => now()->addDays(3)->toDateString(),
            'tanggal_selesai' => now()->addDays(5)->toDateString(),
            'waktu_ambil' => '09:00',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'opsi_pengemudi' => 'Lepas kunci',
            'total_harga' => 700000,
            'status_pesanan' => $statusPesanan,
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'jumlah_bayar' => 700000,
            'status_pembayaran' => $statusPembayaran,
            'metode_pembayaran' => 'Transfer bank',
            'referensi_pembayaran' => 'REF-'.$suffix,
            'waktu_bayar' => now()->subMinutes(15),
        ]);

        return [$customer, $order->load(['pembayaran', 'mobil', 'user'])];
    }
}
