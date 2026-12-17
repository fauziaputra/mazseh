<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\PesanKontak;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class Issue2CriticalFixesTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pastikan form Hubungi Kami menyimpan pesan valid ke database dan menolak topik tidak resmi.
     */
    public function test_contact_form_persists_message_to_database(): void
    {
        $response = $this->from(route('contact'))->post(route('contact.submit'), [
            'name' => 'Sari Wulandari',
            'email' => 'sari.kontak@test.com',
            'topic' => 'Pilihan mobil',
            'message' => 'Halo MAZSEH, mohon rekomendasi mobil keluarga untuk perjalanan 3 hari.',
        ]);

        $response->assertRedirect(route('contact'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('pesan_kontak', [
            'nama' => 'Sari Wulandari',
            'email' => 'sari.kontak@test.com',
            'topik' => 'Pilihan mobil',
            'status' => 'baru',
            'user_id' => null,
        ]);

        $invalidResponse = $this->from(route('contact'))->post(route('contact.submit'), [
            'name' => 'Sari Wulandari',
            'email' => 'sari.invalid@test.com',
            'topic' => 'Topik Sembarang',
            'message' => 'Pesan dengan topik yang tidak terdaftar pada form.',
        ]);

        $invalidResponse->assertRedirect(route('contact'));
        $invalidResponse->assertSessionHasErrors('topic');
        $this->assertDatabaseMissing('pesan_kontak', [
            'email' => 'sari.invalid@test.com',
        ]);
    }

    /**
     * Pastikan halaman kontak menampilkan nomor WhatsApp admin dari konfigurasi dan membatasi spam pengiriman.
     */
    public function test_contact_page_uses_configured_whatsapp_and_rate_limits_submissions(): void
    {
        config()->set('services.whatsapp.admin_number', '6281122334455');

        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('https://wa.me/6281122334455', false)
            ->assertSee('+62 811-2233-4455');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('contact.submit'), [
                'name' => 'Pengirim ' . $attempt,
                'email' => "pengirim{$attempt}@test.com",
                'topic' => 'Lainnya',
                'message' => 'Pesan pengujian rate limiter ke-' . $attempt . ' yang cukup panjang.',
            ])->assertRedirect();
        }

        $this->post(route('contact.submit'), [
            'name' => 'Pengirim 6',
            'email' => 'pengirim6@test.com',
            'topic' => 'Lainnya',
            'message' => 'Pesan keenam dalam satu menit harus ditolak limiter.',
        ])->assertTooManyRequests();
    }

    /**
     * Pastikan hanya admin yang dapat melihat, memperbarui status, dan menghapus pesan masuk serta tercatat di log audit.
     */
    public function test_admin_can_view_update_status_and_delete_contact_messages(): void
    {
        $admin = User::where('email', 'admin@mazseh.demo')->firstOrFail();
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $pelanggan = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        $pesan = PesanKontak::create([
            'user_id' => $pelanggan->id,
            'nama' => 'Dimas Pratama',
            'email' => 'dimas.inbox@test.com',
            'topik' => 'Pesanan saya',
            'pesan' => 'Mohon bantu cek jadwal penjemputan pesanan saya besok pagi.',
            'status' => 'baru',
            'ip_address' => '127.0.0.1',
        ]);

        // Tamu diarahkan ke login; pelanggan dan kasir ditolak 403
        $this->get(route('admin.pesan-kontak.index'))->assertRedirect(route('login'));
        $this->actingAs($pelanggan)->get(route('admin.pesan-kontak.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('admin.pesan-kontak.index'))->assertForbidden();
        $this->actingAs($kasir)
            ->patch(route('admin.pesan-kontak.update-status', $pesan->id_pesan), ['status' => 'dibaca'])
            ->assertForbidden();
        $this->actingAs($pelanggan)
            ->delete(route('admin.pesan-kontak.destroy', $pesan->id_pesan))
            ->assertForbidden();

        // Admin dapat melihat inbox, filter, dan badge menu Pesan Masuk
        $this->actingAs($admin)
            ->get(route('admin.pesan-kontak.index', ['status' => 'baru', 'q' => 'Dimas']))
            ->assertOk()
            ->assertSee('Pesan Masuk')
            ->assertSee('Dimas Pratama')
            ->assertSee('dimas.inbox@test.com')
            ->assertSee('Mohon bantu cek jadwal penjemputan pesanan saya besok pagi.');

        // Admin memperbarui status menjadi selesai + catatan admin
        $this->actingAs($admin)
            ->from(route('admin.pesan-kontak.index'))
            ->patch(route('admin.pesan-kontak.update-status', $pesan->id_pesan), [
                'status' => 'selesai',
                'catatan_admin' => 'Sudah dihubungi via email dan jadwal dikonfirmasi.',
            ])
            ->assertRedirect(route('admin.pesan-kontak.index'))
            ->assertSessionHas('success');

        $pesan->refresh();
        $this->assertSame('selesai', $pesan->status);
        $this->assertSame('Sudah dihubungi via email dan jadwal dikonfirmasi.', $pesan->catatan_admin);
        $this->assertSame($admin->id, $pesan->ditangani_oleh);
        $this->assertNotNull($pesan->ditangani_at);

        $this->assertDatabaseHas('log_activity', [
            'user_id' => $admin->id,
            'tabel_terdampak' => 'pesan_kontak',
            'jenis_aksi' => 'UPDATE',
            'keterangan' => "Memperbarui status pesan kontak #{$pesan->id_pesan} dari Dimas Pratama menjadi selesai.",
        ]);

        // Admin menghapus pesan kontak
        $idPesan = $pesan->id_pesan;
        $this->actingAs($admin)
            ->from(route('admin.pesan-kontak.index'))
            ->delete(route('admin.pesan-kontak.destroy', $idPesan))
            ->assertRedirect(route('admin.pesan-kontak.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('pesan_kontak', [
            'id_pesan' => $idPesan,
        ]);

        $this->assertDatabaseHas('log_activity', [
            'user_id' => $admin->id,
            'tabel_terdampak' => 'pesan_kontak',
            'jenis_aksi' => 'DELETE',
            'keterangan' => "Menghapus pesan kontak #{$idPesan} dari Dimas Pratama.",
        ]);
    }

    /**
     * Pastikan halaman pembayaran menampilkan tautan WA QRIS kasir, tombol salin rekening/nominal, dan sinkronisasi old input.
     */
    public function test_payment_page_displays_qris_whatsapp_link_and_bank_copy_controls(): void
    {
        config()->set('services.whatsapp.kasir_number', '6285785180423');
        config()->set('mazseh.bank_name', 'BCA');
        config()->set('mazseh.bank_account_number', '800-992-1234');
        config()->set('mazseh.bank_account_holder', 'MAZSEH');

        $pelanggan = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $kodeBooking = 'MZS-QRIS-' . strtoupper(Str::random(4));
        $transaksi = Transaksi::create([
            'user_id' => $pelanggan->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => $kodeBooking,
            'tanggal_mulai' => now()->addDays(20)->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(22)->format('Y-m-d'),
            'waktu_ambil' => '09:00',
            'total_harga' => 700000,
            'status_pesanan' => 'menunggu_pembayaran',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now(),
            'batas_bayar_at' => now()->addHours(12),
        ]);

        $response = $this->actingAs($pelanggan)->get(route('orders.payment', $transaksi->id_transaksi));

        $response->assertOk();
        $response->assertSee('https://wa.me/6285785180423?text=', false);
        $response->assertSee($kodeBooking);
        $response->assertSee('Minta QRIS ke Kasir via WhatsApp');
        $response->assertSee('data-copy-text="8009921234"', false);
        $response->assertSee('data-copy-text="700000"', false);
        $response->assertSee('data-copy-text="' . $kodeBooking . '"', false);
        $response->assertSee('id="payment-countdown"', false);

        // Pastikan tautan WA benar-benar memuat kode booking transaksi
        $content = $response->getContent();
        $this->assertNotFalse($content);
        $this->assertMatchesRegularExpression('/https:\/\/wa\.me\/6285785180423\?text=[^"]*' . preg_quote($kodeBooking, '/') . '/', $content);

        // Pastikan saat validasi gagal dengan old('metode_pembayaran') === 'QRIS', panel QRIS tampil tanpa atribut hidden
        $oldQrisResponse = $this->actingAs($pelanggan)
            ->withSession(['_old_input' => ['metode_pembayaran' => 'QRIS']])
            ->get(route('orders.payment', $transaksi->id_transaksi));

        $oldQrisResponse->assertOk();
        $oldQrisHtml = (string) $oldQrisResponse->getContent();
        $this->assertMatchesRegularExpression('/<div[^>]*data-pay-panel="Transfer bank"[^>]*\bhidden\b/', $oldQrisHtml);
        $this->assertDoesNotMatchRegularExpression('/<div[^>]*data-pay-panel="QRIS"[^>]*\bhidden\b/', $oldQrisHtml);
    }

    /**
     * Pastikan dropdown kota pengambilan di katalog membaca kota secara dinamis dari database dan menyaring dengan akurat.
     */
    public function test_catalog_city_filter_renders_dynamic_cities_from_database(): void
    {
        $kategori = KategoriMobil::firstOrFail();
        $otherCityCar = KatalogMobil::where('kota', '!=', 'Yogyakarta')->firstOrFail();
        $suffix = strtolower(Str::random(6));
        $yogyaModel = 'Honda BR-V Jogja ' . strtoupper($suffix);

        KatalogMobil::create([
            'id_kategori' => $kategori->id_kategori,
            'plat_nomor' => 'AB ' . random_int(1000, 9999) . ' ' . strtoupper(Str::random(2)),
            'merk_model' => $yogyaModel,
            'slug' => 'honda-brv-jogja-' . $suffix,
            'harga_sewa' => 420000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 0,
            'tahun' => 2025,
            'transmisi' => 'Otomatis',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Bensin',
            'kota' => 'Yogyakarta',
            'foto_mobil' => 'assets/avanza.webp',
        ]);

        $this->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('<option value="Yogyakarta"', false);

        $this->get(route('catalog.index', ['city' => 'Yogyakarta']))
            ->assertOk()
            ->assertSee($yogyaModel)
            ->assertDontSee($otherCityCar->merk_model);
    }
}
