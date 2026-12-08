<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CustomerFlowTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pastikan halaman login dan registrasi dapat diakses tamu.
     */
    public function test_auth_pages_accessible(): void
    {
        $this->get('/login')->assertStatus(200)->assertSee('Selamat datang kembali');
        $this->get('/register')->assertStatus(200)->assertSee('Buat akun MAZSEH');
        $this->get('/forgot-password')->assertStatus(200)->assertSee('Lupa kata sandi?');
    }

    /**
     * Pastikan proses checkout, upload dokumen, titik jemput GPS, dan pembayaran berjalan lancar.
     */
    public function test_customer_complete_rental_flow(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->first();
        $this->assertNotNull($user);

        $car = KatalogMobil::where('slug', 'avanza')->first();
        $this->assertNotNull($car);

        // 1. Akses Checkout (sebagai pelanggan yang login dengan rentang tanggal tersedia)
        $start = now()->addDays(10)->format('Y-m-d');
        $end = now()->addDays(12)->format('Y-m-d');
        $checkoutPage = $this->actingAs($user)->get('/checkout/'.$car->slug."?start={$start}&end={$end}");
        $checkoutPage->assertStatus(200);
        $checkoutPage->assertSee('Lengkapi rencana perjalanan');
        $checkoutPage->assertSee('Titik Koordinat GPS');

        // 2. Submit Pemesanan Checkout
        $response = $this->actingAs($user)->post('/checkout/'.$car->slug, [
            'start' => now()->addDays(10)->format('Y-m-d'),
            'end' => now()->addDays(12)->format('Y-m-d'),
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Semarang Barat, Jl. Pemuda No. 88',
            'latitude' => '-6.974300',
            'longitude' => '110.418400',
            'name' => $user->name,
            'phone' => '081234567890',
            'sim_number' => 'SIM-A-33740123456',
            'catatan' => 'Mohon siapkan unit bersih.',
        ]);

        $response->assertRedirect();

        $transaksi = Transaksi::where('user_id', $user->id)
            ->where('tanggal_mulai', now()->addDays(10)->format('Y-m-d'))
            ->first();

        $this->assertNotNull($transaksi);
        $this->assertEquals('-6.974300', $transaksi->latitude);
        $this->assertEquals('110.418400', $transaksi->longitude);
        $this->assertEquals('menunggu_pembayaran', $transaksi->status_pesanan);

        // 3. Akses Halaman Pembayaran
        $paymentPage = $this->actingAs($user)->get('/orders/'.$transaksi->id_transaksi.'/payment');
        $paymentPage->assertStatus(200);
        $paymentPage->assertSee('Pilih metode pembayaran');

        // 4. Submit Pembayaran
        $submitPay = $this->actingAs($user)->post('/orders/'.$transaksi->id_transaksi.'/payment', [
            'metode_pembayaran' => 'QRIS',
            'referensi_pembayaran' => 'QRIS-TEST-9901',
        ]);

        $submitPay->assertRedirect(route('orders.confirmed', $transaksi->id_transaksi));
        $transaksi->refresh();
        $this->assertEquals('menunggu_pembayaran', $transaksi->status_pesanan);
        $this->assertTrue($transaksi->pembayaran->isAwaitingVerification());

        // 5. Akses Halaman Konfirmasi; kuitansi baru tersedia setelah kasir memverifikasi
        $this->actingAs($user)->get('/orders/'.$transaksi->id_transaksi.'/confirmed')
            ->assertStatus(200)
            ->assertSee('Konfirmasi Pembayaran Terkirim!');

        $this->actingAs($user)->get('/orders/'.$transaksi->id_transaksi.'/receipt')
            ->assertRedirect(route('orders.show', $transaksi->id_transaksi));

        // 6. Akses Halaman Profil & Update
        $this->actingAs($user)->get('/profile')
            ->assertStatus(200)
            ->assertSee('Profil saya');

        $profileUpdate = $this->actingAs($user)->put('/profile', [
            'name' => 'Pelanggan Updated',
            'email' => $user->email,
            'phone' => '081234567899',
            'city' => 'Semarang',
            'address' => 'Jl. Pandanaran No. 100, Semarang',
            'sim_number' => 'SIM-A-33740123456',
        ]);
        $profileUpdate->assertRedirect();
        $user->refresh();
        $this->assertEquals('Pelanggan Updated', $user->name);
    }

    /**
     * Pastikan pembayaran via Transfer bank tetap berstatus pending hingga diverifikasi kasir.
     */
    public function test_pembayaran_transfer_bank_menunggu_verifikasi_kasir(): void
    {
        $pelanggan = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'agya')->firstOrFail();

        $start = now()->addDays(15)->format('Y-m-d');
        $end = now()->addDays(17)->format('Y-m-d');

        $this->actingAs($pelanggan)
            ->post('/checkout/'.$car->slug, [
                'start' => $start,
                'end' => $end,
                'waktu_ambil' => '10:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten, Jl. Pemuda No. 88',
                'latitude' => '-6.974300',
                'longitude' => '110.418400',
                'name' => $pelanggan->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-33740123456',
                'catatan' => 'Pembayaran akan dilakukan melalui Transfer bank.',
            ])
            ->assertRedirect();

        $transaksi = Transaksi::with('pembayaran')
            ->where('user_id', $pelanggan->id)
            ->where('id_mobil', $car->id_mobil)
            ->where('tanggal_mulai', $start)
            ->firstOrFail();

        $this->actingAs($pelanggan)
            ->post(route('orders.payment.submit', $transaksi->id_transaksi), [
                'metode_pembayaran' => 'Transfer bank',
                'referensi_pembayaran' => 'TRF-BCA-202601',
            ])
            ->assertRedirect(route('orders.confirmed', $transaksi->id_transaksi));

        $transaksi->refresh();
        $pembayaran = $transaksi->pembayaran->fresh();

        $this->assertSame('Transfer bank', $pembayaran->metode_pembayaran);
        $this->assertSame('pending', $pembayaran->status_pembayaran);
        $this->assertTrue($pembayaran->isAwaitingVerification());
        $this->assertSame('menunggu_pembayaran', $transaksi->status_pesanan);

        // Setelah kasir memverifikasi pembayaran, status menjadi lunas dan pesanan dikonfirmasi
        $this->actingAs($kasir)
            ->post(route('kasir.pembayaran.verify', $pembayaran->id_pembayaran), [
                'keputusan' => 'terima',
                'catatan' => 'Transfer bank telah diterima di rekening MAZSEH.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('lunas', $pembayaran->fresh()->status_pembayaran);
        $this->assertSame($kasir->id, $pembayaran->fresh()->kasir_id);
        $this->assertSame('dikonfirmasi', $transaksi->fresh()->status_pesanan);
    }

    /**
     * Riwayat pada detail pesanan harus mengikuti status pesanan terkini.
     */
    public function test_riwayat_pesanan_mengikuti_status_pesanan(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $order = Transaksi::create([
            'user_id' => $user->id,
            'id_mobil' => KatalogMobil::where('slug', 'avanza')->firstOrFail()->id_mobil,
            'kode_booking' => 'MZS-RIWAYAT',
            'tanggal_mulai' => '2027-03-01',
            'tanggal_selesai' => '2027-03-03',
            'waktu_ambil' => '09:00',
            'total_harga' => 700000,
            'status_pesanan' => 'menunggu_pembayaran',
            'titik_jemput' => 'Pool MAZSEH',
            'waktu_pesan' => now(),
        ]);

        $expectedTexts = [
            'menunggu_pembayaran' => 'Menunggu pembayaran terverifikasi.',
            'dikonfirmasi' => 'Unit siap diserahterimakan.',
            'sedang_disewa' => 'Unit sedang disewa.',
            'selesai' => 'Unit sudah dikembalikan. Sewa selesai.',
            'dibatalkan' => 'Pesanan dibatalkan sebelum pembayaran diterima',
        ];

        foreach ($expectedTexts as $status => $text) {
            $order->update(['status_pesanan' => $status]);
            $page = $this->actingAs($user)->get('/orders/'.$order->id_transaksi)->assertOk()->assertSee($text);

            if ($status !== 'menunggu_pembayaran') {
                $page->assertDontSee('Menunggu pembayaran terverifikasi.');
            }
        }
    }
}
