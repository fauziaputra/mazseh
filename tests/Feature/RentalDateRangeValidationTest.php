<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\RentalDateRangeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RentalDateRangeValidationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pastikan pengecekan ketersediaan armada selalu menolak rentang tanggal terbalik, sama, atau tidak valid.
     */
    public function test_is_available_for_dates_rejects_invalid_and_non_positive_ranges(): void
    {
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        $this->assertFalse($car->isAvailableForDates('2027-06-20', '2027-06-10'));
        $this->assertFalse($car->isAvailableForDates('2027-06-20', '2027-06-20'));
        $this->assertFalse($car->isAvailableForDates('2027-02-31', '2027-03-02'));
        $this->assertFalse($car->isAvailableForDates('bukan-tanggal', '2027-06-22'));
        $this->assertFalse($car->isAvailableForDates('', '2027-06-22'));
    }

    /**
     * Pastikan halaman detail mobil menampilkan error, mempertahankan nilai tanggal, dan memblokir tombol sewa saat rentang terbalik.
     */
    public function test_catalog_show_blocks_booking_when_end_is_before_or_equal_to_start(): void
    {
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $start = now()->addDays(13)->format('Y-m-d');
        $end = now()->addDays(3)->format('Y-m-d');
        $expectedMinEnd = now()->addDays(14)->format('Y-m-d');

        $response = $this->get(route('catalog.show', ['slug' => $car->slug, 'start' => $start, 'end' => $end]));

        $response->assertStatus(200);
        $response->assertSee('id="detail-availability-notice" class="notice error"', false);
        $response->assertSee('data-server-error="'.RentalDateRangeService::ERROR_END_NOT_AFTER_START.'"', false);
        $response->assertSee('aria-invalid="true" aria-describedby="detail-end-error"', false);
        $response->assertSee('Tanggal tidak valid');
        $response->assertSee('Rentang Tanggal Tidak Valid');
        $response->assertSee('value="'.$start.'"', false);
        $response->assertSee('value="'.$end.'"', false);
        $response->assertSee('min="'.$expectedMinEnd.'"', false);
        $response->assertSee('<strong id="detail-days" data-schedule-update data-schedule-clear>-</strong>', false);
        $response->assertSee('<strong id="detail-estimate" data-schedule-update data-schedule-clear>-</strong>', false);
        $response->assertDontSee('Mobil tersedia untuk');
        $response->assertDontSee('Sewa Mobil Ini');

        $sameDay = $this->get(route('catalog.show', ['slug' => $car->slug, 'start' => $start, 'end' => $start]));
        $sameDay->assertStatus(200);
        $sameDay->assertSee('data-server-error="'.RentalDateRangeService::ERROR_END_NOT_AFTER_START.'"', false);
        $sameDay->assertSee('id="detail-availability-notice" class="notice error"', false);
        $sameDay->assertDontSee('Sewa Mobil Ini');
    }

    /**
     * Pastikan halaman detail mobil menangani tanggal lampau, format rusak, kosong, dan array query tanpa error 500.
     */
    public function test_catalog_show_handles_past_malformed_empty_and_array_query_dates(): void
    {
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $pastStart = now()->subDays(2)->format('Y-m-d');
        $futureEnd = now()->addDays(3)->format('Y-m-d');

        $this->get(route('catalog.show', ['slug' => $car->slug, 'start' => $pastStart, 'end' => $futureEnd]))
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_START_PAST.'"', false)
            ->assertSee('aria-invalid="true" aria-describedby="detail-start-error"', false)
            ->assertDontSee('Sewa Mobil Ini');

        $this->get('/cars/'.$car->slug.'?start=2027-02-31&end='.$futureEnd)
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_START_INVALID.'"', false)
            ->assertDontSee('Sewa Mobil Ini');

        $this->get('/cars/'.$car->slug.'?start=&end='.$futureEnd)
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_START_REQUIRED.'"', false)
            ->assertDontSee('Sewa Mobil Ini');

        $this->get('/cars/'.$car->slug.'?start[]=bad&end='.$futureEnd)
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_START_INVALID.'"', false)
            ->assertDontSee('Sewa Mobil Ini');
    }

    /**
     * Pastikan halaman detail mobil mengisi default tanggal kembali +2 hari bila hanya parameter start valid yang dikirim.
     */
    public function test_catalog_show_defaults_end_two_days_after_start_when_only_start_provided(): void
    {
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $start = now()->addDays(40)->format('Y-m-d');
        $expectedEnd = now()->addDays(42)->format('Y-m-d');

        $response = $this->get(route('catalog.show', ['slug' => $car->slug, 'start' => $start]));

        $response->assertStatus(200);
        $response->assertSee('value="'.$start.'"', false);
        $response->assertSee('value="'.$expectedEnd.'"', false);
        $response->assertSee('<strong id="detail-days" data-schedule-update data-schedule-clear>2 hari</strong>', false);
        $response->assertDontSee('data-server-error=', false);
        $response->assertDontSee('id="detail-availability-notice" class="notice error"', false);
    }

    /**
     * Pastikan checkout menolak akses langsung dengan rentang tanggal tidak valid dan mengarahkan balik ke detail mobil.
     */
    public function test_checkout_create_redirects_back_for_invalid_date_ranges(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $start = now()->addDays(13)->format('Y-m-d');
        $end = now()->addDays(3)->format('Y-m-d');

        $this->actingAs($customer)
            ->get(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->assertRedirect(route('catalog.show', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->assertSessionHas('error', RentalDateRangeService::ERROR_END_NOT_AFTER_START);

        $this->actingAs($customer)
            ->get('/checkout/'.$car->slug.'?start=bukan-tanggal&end='.$end)
            ->assertRedirect('/cars/'.$car->slug.'?start=bukan-tanggal&end='.$end)
            ->assertSessionHas('error', RentalDateRangeService::ERROR_START_INVALID);

        $pastStart = now()->subDay()->format('Y-m-d');
        $this->actingAs($customer)
            ->get(route('checkout.create', ['slug' => $car->slug, 'start' => $pastStart, 'end' => $start]))
            ->assertRedirect(route('catalog.show', ['slug' => $car->slug, 'start' => $pastStart, 'end' => $start]))
            ->assertSessionHas('error', RentalDateRangeService::ERROR_START_PAST);
    }

    public function test_checkout_rejects_dates_booked_after_the_customer_checked_availability(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $otherCustomer = User::factory()->create();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $start = now()->addDays(90)->format('Y-m-d');
        $end = now()->addDays(93)->format('Y-m-d');
        $dates = ['start' => $start, 'end' => $end];
        $detail = ['slug' => $car->slug, ...$dates];
        $catalog = ['query' => $car->merk_model, ...$dates];

        $this->actingAs($customer)
            ->get(route('catalog.index', $catalog))
            ->assertOk()
            ->assertSeeInOrder(['Periksa Jadwal', 'id="catalog-availability-notice"', 'data-schedule-available'], false);

        $this->get(route('catalog.show', $detail))
            ->assertOk()
            ->assertSeeInOrder(['Periksa Jadwal', 'Mobil tersedia untuk', 'Sewa Mobil Ini']);

        $this->get(route('checkout.create', $detail))->assertOk();

        Transaksi::create([
            'user_id' => $otherCustomer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-CEKJDL',
            'tanggal_mulai' => now()->addDays(91)->format('Y-m-d'),
            'tanggal_selesai' => $end,
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'total_harga' => (float) $car->harga_sewa * 2,
            'status_pesanan' => 'dikonfirmasi',
        ]);

        $this->from(route('checkout.create', $detail))
            ->post(route('checkout.store', $car->slug), [
                ...$dates,
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten',
                'name' => $customer->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-998877',
            ])
            ->assertRedirect(route('catalog.show', $detail));

        $this->get(route('catalog.show', $detail))
            ->assertOk()
            ->assertSeeInOrder(['Periksa Jadwal', 'Mobil sudah dipesan', 'Unit Tidak Tersedia'])
            ->assertDontSee('Sewa Mobil Ini');

        $this->get(route('catalog.index', $catalog))
            ->assertOk()
            ->assertDontSee('<article class="car-card" data-schedule-available', false);

        $this->assertDatabaseMissing('transaksi', [
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'tanggal_mulai' => $start,
        ]);
    }

    /**
     * Pastikan halaman checkout memakai validasi Opsi B (tanpa auto-ubah endInput) dan store menolak rentang terbalik.
     */
    public function test_checkout_renders_option_b_range_and_store_rejects_invalid_range(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();
        $start = now()->addDays(60)->format('Y-m-d');
        $end = now()->addDays(63)->format('Y-m-d');
        $expectedMinEnd = now()->addDays(61)->format('Y-m-d');

        $this->actingAs($customer)
            ->get(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->assertStatus(200)
            ->assertSee('data-rental-range="1"', false)
            ->assertSee('min="'.$expectedMinEnd.'"', false)
            ->assertDontSee('endInput.value = minEnd', false);

        $this->actingAs($customer)
            ->from(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->post(route('checkout.store', $car->slug), [
                'start' => $end,
                'end' => $start,
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten',
                'name' => $customer->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-998877',
            ])
            ->assertSessionHasErrors([
                'end' => RentalDateRangeService::ERROR_END_NOT_AFTER_START,
            ]);

        $this->actingAs($customer)
            ->followingRedirects()
            ->from(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->post(route('checkout.store', $car->slug), [
                'start' => $end,
                'end' => $start,
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten',
                'name' => $customer->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-998877',
            ])
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_END_NOT_AFTER_START.'"', false)
            ->assertSee('aria-invalid="true" aria-describedby="checkout-end-error"', false)
            ->assertSee('<strong id="summary-grand-total">-</strong>', false);
    }

    /**
     * Pastikan beranda dan katalog menampilkan error serta tidak menandai mobil tersedia saat query tanggal tidak valid.
     */
    public function test_home_and_catalog_index_handle_invalid_query_date_ranges(): void
    {
        $start = now()->addDays(15)->format('Y-m-d');
        $end = now()->addDays(5)->format('Y-m-d');

        $catalogResponse = $this->get(route('catalog.index', ['start' => $start, 'end' => $end]));
        $catalogResponse->assertStatus(200);
        $catalogResponse->assertSee('data-server-error="'.RentalDateRangeService::ERROR_END_NOT_AFTER_START.'"', false);
        $catalogResponse->assertSee('aria-invalid="true" aria-describedby="filter-end-error"', false);
        $catalogResponse->assertSee('Rentang tanggal belum valid');
        $catalogResponse->assertSee('Tanggal tidak valid');
        $catalogResponse->assertDontSee('<span>Tersedia</span>', false);

        $homeResponse = $this->get(route('home', ['start' => $start, 'end' => $end]));
        $homeResponse->assertStatus(200);
        $homeResponse->assertSee('data-server-error="'.RentalDateRangeService::ERROR_END_NOT_AFTER_START.'"', false);
        $homeResponse->assertSee('aria-invalid="true" aria-describedby="home-date-error"', false);
        $homeResponse->assertDontSee('<span>Tersedia</span>', false);

        $this->get('/cars?start[]=bad&end=abc')
            ->assertStatus(200)
            ->assertSee('data-server-error="'.RentalDateRangeService::ERROR_START_INVALID.'"', false);
    }

    /**
     * Pastikan formulir walk-in kasir memakai validasi rentang dinamis dan menolak rentang terbalik.
     */
    public function test_kasir_walk_in_enforces_date_range_validation(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        $this->actingAs($kasir)
            ->get(route('kasir.transaksi.create'))
            ->assertStatus(200)
            ->assertSee('data-rental-range="1"', false)
            ->assertSee('id="walkin-end-error"', false)
            ->assertDontSee('data-server-error=', false);

        $this->actingAs($kasir)
            ->post(route('kasir.transaksi.store'), [
                'user_id' => $customer->id,
                'sim_number' => 'SIM-A-112233',
                'id_mobil' => $car->id_mobil,
                'start' => now()->addDays(10)->format('Y-m-d'),
                'end' => now()->addDays(5)->format('Y-m-d'),
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten',
                'metode_pembayaran' => 'Tunai di kasir',
            ])
            ->assertSessionHasErrors([
                'end' => 'Tanggal selesai sewa harus setelah tanggal mulai.',
            ]);
    }

    /**
     * Pastikan formulir reschedule kasir memakai validasi rentang dinamis dan menolak rentang terbalik.
     */
    public function test_kasir_reschedule_enforces_date_range_validation(): void
    {
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        $orderStart = now()->addDays(50)->format('Y-m-d');
        $orderEnd = now()->addDays(52)->format('Y-m-d');
        $expectedRescheduleMinEnd = now()->addDays(51)->format('Y-m-d');

        $order = Transaksi::create([
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-TSTRNG',
            'tanggal_mulai' => $orderStart,
            'tanggal_selesai' => $orderEnd,
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'total_harga' => (float) $car->harga_sewa * 2,
            'status_pesanan' => 'dikonfirmasi',
        ]);

        Pembayaran::create([
            'id_transaksi' => $order->id_transaksi,
            'metode_pembayaran' => 'Tunai di kasir',
            'jumlah_bayar' => (float) $car->harga_sewa * 2,
            'status_pembayaran' => 'lunas',
            'waktu_bayar' => now(),
            'verified_by' => $kasir->id,
        ]);

        $this->actingAs($kasir)
            ->get(route('kasir.transaksi.show', $order->id_transaksi))
            ->assertStatus(200)
            ->assertSee('data-rental-range="1"', false)
            ->assertSee('min="'.$expectedRescheduleMinEnd.'"', false)
            ->assertSee('id="reschedule-end-error"', false);

        $this->actingAs($kasir)
            ->post(route('kasir.transaksi.reschedule', $order->id_transaksi), [
                'start' => now()->addDays(55)->format('Y-m-d'),
                'end' => now()->addDays(54)->format('Y-m-d'),
                'waktu_ambil' => '10:00',
                'alasan_reschedule' => 'Uji tanggal terbalik',
            ])
            ->assertSessionHasErrors([
                'end' => 'Tanggal selesai baru harus setelah tanggal mulai.',
            ]);
    }
}
