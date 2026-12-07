<?php

namespace Tests\Feature;

use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\LogActivity;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasirFlowTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * Memastikan pelanggan ditolak (HTTP 403) saat mengakses halaman panel kasir.
     */
    public function test_pelanggan_ditolak_mengakses_halaman_kasir(): void
    {
        $pelanggan = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        $this->actingAs($pelanggan)
            ->get('/kasir')
            ->assertStatus(403);
    }

    /**
     * Memastikan akun kasir dan admin sama-sama dapat mengakses dashboard panel kasir.
     */
    public function test_kasir_dan_admin_dapat_mengakses_dashboard_kasir(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();

        $this->actingAs($kasir)
            ->get('/kasir')
            ->assertStatus(200);

        $this->actingAs($admin)
            ->get('/kasir')
            ->assertStatus(200);
    }

    /**
     * Memastikan kasir dapat memverifikasi pembayaran pending MZS-1028 menjadi lunas dan tercatat di log aktivitas.
     */
    public function test_kasir_dapat_memverifikasi_pembayaran_pending_menjadi_lunas(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $transaksi = Transaksi::with('pembayaran')
            ->where('kode_booking', 'MZS-1028')
            ->firstOrFail();
        $pembayaran = $transaksi->pembayaran;

        $this->assertNotNull($pembayaran);
        $this->assertSame('menunggu_pembayaran', $transaksi->status_pesanan);
        $this->assertSame('pending', $pembayaran->status_pembayaran);

        $this->actingAs($kasir)
            ->post(route('kasir.pembayaran.verify', $pembayaran->id_pembayaran), [
                'keputusan' => 'terima',
                'catatan' => 'Mutasi transfer bank telah diverifikasi kasir.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pembayaran->refresh();
        $transaksi->refresh();

        $this->assertSame('lunas', $pembayaran->status_pembayaran);
        $this->assertSame($kasir->id, $pembayaran->kasir_id);
        $this->assertSame('dikonfirmasi', $transaksi->status_pesanan);
        $this->assertTrue(
            LogActivity::where('user_id', $kasir->id)
                ->where('tabel_terdampak', 'pembayaran')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', 'like', '%MZS-1028%')
                ->exists()
        );
    }

    /**
     * Memastikan kasir dapat melakukan serah-terima dan pengembalian unit pada transaksi MZS-1027.
     */
    public function test_kasir_dapat_melakukan_serah_terima_dan_pengembalian_unit(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $transaksi = Transaksi::with(['mobil', 'pembayaran'])
            ->where('kode_booking', 'MZS-1027')
            ->firstOrFail();

        $this->assertSame('dikonfirmasi', $transaksi->status_pesanan);
        $this->assertSame('lunas', $transaksi->pembayaran?->status_pembayaran);

        $this->actingAs($kasir)
            ->post(route('kasir.transaksi.handover', $transaksi->id_transaksi))
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaksi->refresh();
        $this->assertSame('sedang_disewa', $transaksi->status_pesanan);
        $this->assertSame('disewakan', $transaksi->mobil->fresh()->status_ketersediaan);

        $this->actingAs($kasir)
            ->post(route('kasir.transaksi.return', $transaksi->id_transaksi))
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaksi->refresh();
        $this->assertSame('selesai', $transaksi->status_pesanan);
        $this->assertSame('tersedia', $transaksi->mobil->fresh()->status_ketersediaan);
    }

    /**
     * Memastikan kasir dapat membuat transaksi walk-in pelanggan baru dengan status langsung lunas.
     */
    public function test_kasir_dapat_membuat_transaksi_walk_in_langsung_lunas(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'agya')->firstOrFail();

        $response = $this->actingAs($kasir)
            ->post(route('kasir.transaksi.store'), [
                'customer_name' => 'Andi Walkin',
                'customer_email' => 'andi.walkin@mazseh.test',
                'customer_phone' => '081234509876',
                'sim_number' => 'SIM-A-88776655',
                'id_mobil' => $car->id_mobil,
                'start' => now()->addDays(3)->format('Y-m-d'),
                'end' => now()->addDays(5)->format('Y-m-d'),
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten, Jl. Pemuda No. 88',
                'metode_pembayaran' => 'Tunai di kasir',
                'referensi_pembayaran' => 'TUNAI-WLK-001',
                'langsung_lunas' => 1,
                'catatan' => 'Transaksi walk-in langsung lunas di loket.',
            ]);

        $customer = User::where('email', 'andi.walkin@mazseh.test')->first();
        $this->assertNotNull($customer);

        $transaksi = Transaksi::with('pembayaran')
            ->where('user_id', $customer->id)
            ->first();

        $this->assertNotNull($transaksi);
        $response->assertRedirect(route('kasir.transaksi.show', $transaksi->id_transaksi));
        $this->assertSame('dikonfirmasi', $transaksi->status_pesanan);
        $this->assertSame('lunas', $transaksi->pembayaran?->status_pembayaran);
        $this->assertSame($kasir->id, $transaksi->pembayaran?->kasir_id);
    }

    /**
     * Memastikan kasir dapat memproses refund MZS-1026 dan memverifikasi dokumen milik Budi.
     */
    public function test_kasir_dapat_memproses_refund_dan_verifikasi_dokumen_pelanggan(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();

        $refundOrder = Transaksi::with('pembayaran')
            ->where('kode_booking', 'MZS-1026')
            ->firstOrFail();
        $pembayaran = $refundOrder->pembayaran;

        $this->assertNotNull($pembayaran);
        $this->assertSame('menunggu_proses', $pembayaran->status_refund);

        $this->actingAs($kasir)
            ->post(route('kasir.refund.process', $pembayaran->id_pembayaran), [
                'jumlah_refund' => 1700000,
                'catatan' => 'Refund penuh telah ditransfer ke rekening pelanggan.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $pembayaran->refresh();
        $this->assertSame('selesai', $pembayaran->status_refund);
        $this->assertSame(1700000.0, (float) $pembayaran->jumlah_refund);

        $budi = User::where('email', 'budi@gmail.com')->firstOrFail();
        $dokumenBudi = DocumentPelanggan::where('user_id', $budi->id)->firstOrFail();
        $this->assertSame('menunggu_validasi', $dokumenBudi->status_verifikasi);

        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.verify', $dokumenBudi->id_dokumen), [
                'status_verifikasi' => 'disetujui',
                'catatan_verifikasi' => 'KTP dan SIM A sesuai identitas asli.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('disetujui', $dokumenBudi->fresh()->status_verifikasi);
    }
}
