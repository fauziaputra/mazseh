<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\Transaksi;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutGpsReverseGeocodeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    /**
     * Endpoint reverse geocoding mengembalikan alamat Indonesia terformat dan meng-cache hasil sukses.
     */
    public function test_customer_can_reverse_geocode_gps_coordinates_with_cache(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Jl. Pemuda No. 88, Kabupaten, Klaten Tengah, Kabupaten Klaten, Jawa Tengah, Indonesia',
                'address' => [
                    'road' => 'Jl. Pemuda',
                    'house_number' => '88',
                    'village' => 'Kabupaten',
                    'city_district' => 'Klaten Tengah',
                    'county' => 'Kabupaten Klaten',
                    'state' => 'Jawa Tengah',
                ],
            ], 200),
        ]);

        $firstResponse = $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => -7.705800,
                'longitude' => 110.601500,
            ]));

        $firstResponse->assertOk()
            ->assertJson([
                'ok' => true,
                'address' => 'Jl. Pemuda No. 88, Kabupaten, Klaten Tengah, Kabupaten Klaten, Jawa Tengah',
                'latitude' => '-7.705800',
                'longitude' => '110.601500',
                'source' => 'nominatim',
            ]);

        Http::assertSent(function (HttpClientRequest $request): bool {
            return str_starts_with($request->url(), 'https://nominatim.openstreetmap.org/reverse')
                && $request->hasHeader('User-Agent')
                && str_contains((string) $request->header('Accept-Language')[0], 'id');
        });

        // Panggilan kedua pada koordinat yang sama harus memakai cache tanpa menembak API lagi
        $secondResponse = $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => -7.705800,
                'longitude' => 110.601500,
            ]));

        $secondResponse->assertOk()
            ->assertJson([
                'ok' => true,
                'address' => 'Jl. Pemuda No. 88, Kabupaten, Klaten Tengah, Kabupaten Klaten, Jawa Tengah',
                'source' => 'cache',
            ]);

        Http::assertSentCount(1);
    }

    /**
     * Ketika detail terstruktur kosong, reverse geocoding jatuh kembali ke display_name Nominatim.
     */
    public function test_reverse_geocode_falls_back_to_display_name(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        Http::fake([
            'https://nominatim.openstreetmap.org/reverse*' => Http::response([
                'display_name' => 'Alun-Alun Klaten, Jawa Tengah',
                'address' => [],
            ], 200),
        ]);

        $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => -7.705200,
                'longitude' => 110.602100,
            ]))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'address' => 'Alun-Alun Klaten, Jawa Tengah',
            ]);
    }

    /**
     * Kegagalan layanan Nominatim dikembalikan secara aman tanpa error 500 dan tidak di-cache.
     */
    public function test_reverse_geocode_degrades_gracefully_when_upstream_fails(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();

        Http::fakeSequence('https://nominatim.openstreetmap.org/reverse*')
            ->push(['error' => 'Service unavailable'], 503)
            ->push([
                'display_name' => 'Jl. Veteran, Klaten Utara, Kabupaten Klaten, Jawa Tengah',
                'address' => [
                    'road' => 'Jl. Veteran',
                    'city_district' => 'Klaten Utara',
                    'county' => 'Kabupaten Klaten',
                    'state' => 'Jawa Tengah',
                ],
            ], 200);

        $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => -7.690100,
                'longitude' => 110.610200,
            ]))
            ->assertOk()
            ->assertJson([
                'ok' => false,
                'address' => null,
            ]);

        // Kegagalan sebelumnya tidak boleh di-cache sehingga percobaan ulang langsung berhasil
        $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => -7.690100,
                'longitude' => 110.610200,
            ]))
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'address' => 'Jl. Veteran, Klaten Utara, Kabupaten Klaten, Jawa Tengah',
            ]);
    }

    /**
     * Koordinat yang tidak valid ditolak dengan status 422 pada reverse-geocode dan checkout.
     */
    public function test_invalid_coordinates_are_rejected(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $this->actingAs($customer)
            ->getJson(route('checkout.reverse-geocode', [
                'latitude' => 120.5,
                'longitude' => 110.4,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['latitude']);

        $this->actingAs($customer)
            ->post(route('checkout.store', $car->slug), [
                'start' => now()->addDays(20)->format('Y-m-d'),
                'end' => now()->addDays(22)->format('Y-m-d'),
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Antar ke lokasi saya',
                'titik_jemput' => 'Jl. Pemuda Klaten',
                'latitude' => 'bukan-koordinat',
                'longitude' => '999',
                'name' => $customer->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-1234567',
            ])
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }

    /**
     * Tamu dan akun staf tidak boleh mengakses endpoint reverse-geocode pelanggan.
     */
    public function test_reverse_geocode_requires_authenticated_customer(): void
    {
        $this->getJson(route('checkout.reverse-geocode', [
            'latitude' => -7.7058,
            'longitude' => 110.6015,
        ]))->assertUnauthorized();

        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $this->actingAs($kasir)
            ->get(route('checkout.reverse-geocode', [
                'latitude' => -7.7058,
                'longitude' => 110.6015,
            ]))
            ->assertRedirect(route('kasir.dashboard'));
    }

    /**
     * Halaman checkout memuat atribut auto-fill GPS dan transaksi tanpa GPS tetap sah; koordinat tampil di pelanggan & kasir.
     */
    public function test_checkout_supports_optional_gps_and_displays_coordinates_in_detail_views(): void
    {
        $customer = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $start = now()->addDays(25)->format('Y-m-d');
        $end = now()->addDays(27)->format('Y-m-d');

        $this->actingAs($customer)
            ->get(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]))
            ->assertOk()
            ->assertSee(route('checkout.reverse-geocode'), false)
            ->assertSee('autocomplete="street-address"', false)
            ->assertSee('role="status"', false);

        // Pesanan tanpa GPS (kosong) harus tetap berhasil dengan latitude/longitude null
        $this->actingAs($customer)
            ->post(route('checkout.store', $car->slug), [
                'start' => $start,
                'end' => $end,
                'waktu_ambil' => '09:00',
                'opsi_pengemudi' => 'Lepas kunci',
                'metode_pengambilan' => 'Ambil di pool MAZSEH',
                'titik_jemput' => 'Pool MAZSEH Klaten',
                'latitude' => '',
                'longitude' => '',
                'name' => $customer->name,
                'phone' => '081234567890',
                'sim_number' => 'SIM-A-1234567',
            ])
            ->assertRedirect();

        $orderWithoutGps = Transaksi::where('user_id', $customer->id)
            ->where('tanggal_mulai', $start)
            ->firstOrFail();

        $this->assertNull($orderWithoutGps->latitude);
        $this->assertNull($orderWithoutGps->longitude);

        // Pesanan dengan GPS harus menampilkan koordinat dan tautan peta di detail pelanggan & kasir
        $orderWithGps = Transaksi::create([
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-GPSMAP',
            'tanggal_mulai' => now()->addDays(35)->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(37)->format('Y-m-d'),
            'waktu_ambil' => '10:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Antar ke lokasi saya',
            'titik_jemput' => 'Jl. Pemuda No. 88, Klaten Tengah, Kabupaten Klaten',
            'latitude' => '-7.705800',
            'longitude' => '110.601500',
            'total_harga' => 700000,
            'status_pesanan' => 'menunggu_pembayaran',
            'waktu_pesan' => now(),
        ]);

        $this->actingAs($customer)
            ->get(route('orders.show', $orderWithGps->id_transaksi))
            ->assertOk()
            ->assertSee('-7.705800, 110.601500')
            ->assertSee('Buka Peta');

        $this->actingAs($kasir)
            ->get(route('kasir.transaksi.show', $orderWithGps->id_transaksi))
            ->assertOk()
            ->assertSee('-7.705800, 110.601500')
            ->assertSee('Buka Peta');
    }
}
