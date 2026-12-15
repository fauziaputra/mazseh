<?php

namespace Tests\Feature;

use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Hanya admin yang boleh membuka panel admin; kasir & pelanggan ditolak.
     */
    public function test_only_admin_can_open_admin_panel(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        foreach (['pelanggan', 'kasir'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('admin.dashboard'))
                ->assertForbidden();
        }

        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['admin.dashboard', 'admin.cars.index', 'admin.cars.create', 'admin.users.index', 'kasir.dashboard'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
    }

    /**
     * Login sebagai admin melewati tantangan 2FA TOTP lalu menuju panel admin.
     */
    public function test_admin_login_redirects_to_admin_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin-'.Str::lower(Str::random(6)).'@mazseh.test']);
        $secret = app(TwoFactorService::class)->generateTotpSecret();
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->post(route('login.post'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $this->post(route('two-factor.challenge.verify'), [
            'code' => (new Google2FA)->getCurrentOtp($secret),
        ])->assertRedirect(route('admin.dashboard'));
    }

    /**
     * Admin dapat menambah lalu mengubah unit armada.
     */
    public function test_admin_can_create_and_update_car(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Admin']);
        $plate = 'AD '.Str::upper(Str::random(5));
        $payload = [
            'merk_model' => 'Daihatsu Uji',
            'plat_nomor' => $plate,
            'id_kategori' => $category->id_kategori,
            'harga_sewa' => 300000,
            'status_ketersediaan' => 'tersedia',
            'tahun' => 2025,
            'transmisi' => 'Manual',
            'jumlah_kursi' => 7,
            'bahan_bakar' => 'Bensin',
            'kota' => 'Klaten',
            'fitur' => 'AC kabin, Audio & USB',
        ];

        $this->actingAs($admin)->post(route('admin.cars.store'), $payload)->assertRedirect(route('admin.cars.index'));

        $car = KatalogMobil::where('plat_nomor', $plate)->firstOrFail();
        $this->assertSame(['AC kabin', 'Audio & USB'], $car->fitur);
        $this->assertNotEmpty($car->slug);

        $this->actingAs($admin)->put(route('admin.cars.update', $car->id_mobil), [...$payload, 'harga_sewa' => 325000, 'status_ketersediaan' => 'maintenance'])
            ->assertRedirect(route('admin.cars.index'));

        $car->refresh();
        $this->assertSame(325000.0, (float) $car->harga_sewa);
        $this->assertSame('maintenance', $car->status_ketersediaan);

        $this->actingAs($admin)->post(route('admin.cars.store'), $payload)->assertSessionHasErrors('plat_nomor');
    }

    /**
     * Admin dapat mengubah peran pengguna lain, tetapi tidak perannya sendiri.
     */
    public function test_admin_can_change_roles_except_own(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($admin)->patch(route('admin.users.role', $customer->id), ['role' => 'kasir']);
        $this->assertSame('kasir', $customer->fresh()->role);

        $this->actingAs($admin)->patch(route('admin.users.role', $admin->id), ['role' => 'pelanggan'])->assertSessionHas('error');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    /**
     * Admin dapat menyetujui dokumen pelanggan yang menunggu validasi.
     */
    public function test_admin_can_verify_customer_document(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'pelanggan']);
        DocumentPelanggan::create(['user_id' => $customer->id, 'file_ktp' => '/storage/documents/ktp.jpg', 'file_sim' => '/storage/documents/sim.jpg', 'status_verifikasi' => 'menunggu_validasi']);

        $this->actingAs($admin)->get(route('admin.users.index', ['dokumen' => 1]))->assertOk()->assertSee($customer->email);

        $this->actingAs($admin)->patch(route('admin.users.document', $customer->id), ['status' => 'disetujui']);
        $this->assertSame('disetujui', $customer->dokumenPelanggan()->first()->status_verifikasi);
    }

    /**
     * Dashboard admin menampilkan grafik pendapatan 30 hari (rentang 7/14/30 dapat dipilih), distribusi status, dan unit terlaris dari data asli.
     */
    public function test_admin_dashboard_charts_use_real_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $before = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $todayRevenueBefore = $before->viewData('revenueTrend')->last()['total'];
        $todayCountBefore = $before->viewData('revenueTrend')->last()['count'];
        $statusBefore = $before->viewData('orderStatusDistribution');

        $customer = User::factory()->create(['role' => 'pelanggan']);
        $category = KategoriMobil::create(['nama_kategori' => 'Uji Grafik']);
        $suffix = Str::upper(Str::random(5));
        $car = KatalogMobil::create([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'G '.$suffix,
            'merk_model' => 'Mobil Grafik '.$suffix,
            'slug' => 'mobil-grafik-'.Str::lower($suffix),
            'harga_sewa' => 300000,
            'status_ketersediaan' => 'tersedia',
        ]);

        $leaderCount = (int) Transaksi::where('status_pesanan', '!=', 'dibatalkan')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('id_mobil')
            ->orderByDesc('total')
            ->value('total');
        $completedOrders = $leaderCount + 2;

        foreach (range(1, $completedOrders) as $index) {
            $order = $this->createChartOrder($customer, $car, $suffix.$index, 'selesai');
            Pembayaran::create([
                'id_transaksi' => $order->id_transaksi,
                'jumlah_bayar' => 600000,
                'status_pembayaran' => 'lunas',
                'waktu_bayar' => now()->subHour(),
                'waktu_verifikasi' => now(),
            ]);
        }
        $this->createChartOrder($customer, $car, $suffix.'X', 'dibatalkan');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pendapatan')
            ->assertSee('data-chart-ranges="revenue-chart"', false)
            ->assertSee('data-range="30"', false)
            ->assertSee('Status Pesanan')
            ->assertSee('Unit Terlaris')
            ->assertSee('Mobil Grafik '.$suffix);

        $revenueTrend = $response->viewData('revenueTrend');
        $this->assertCount(30, $revenueTrend);
        $this->assertTrue($revenueTrend->last()['is_today']);
        $this->assertSame(today()->toDateString(), $revenueTrend->last()['date']);
        $this->assertEqualsWithDelta($todayRevenueBefore + 600000 * $completedOrders, $revenueTrend->last()['total'], 0.01);
        $this->assertSame($todayCountBefore + $completedOrders, $revenueTrend->last()['count']);

        $status = $response->viewData('orderStatusDistribution');
        $this->assertSame(['menunggu_pembayaran', 'dikonfirmasi', 'sedang_disewa', 'selesai', 'dibatalkan'], $status->keys()->all());
        $this->assertSame($statusBefore['selesai']['count'] + $completedOrders, $status['selesai']['count']);
        $this->assertSame($statusBefore['dibatalkan']['count'] + 1, $status['dibatalkan']['count']);

        $topCar = $response->viewData('topCars')->first();
        $this->assertSame($car->id_mobil, $topCar['id_mobil']);
        $this->assertSame($completedOrders, $topCar['total_sewa']);
        $this->assertEqualsWithDelta(600000 * $completedOrders, $topCar['omzet'], 0.01);
    }

    /**
     * Buat pesanan uji untuk data grafik dashboard.
     */
    private function createChartOrder(User $customer, KatalogMobil $car, string $code, string $status): Transaksi
    {
        return Transaksi::create([
            'user_id' => $customer->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-G'.$code,
            'tanggal_mulai' => now()->subDays(3)->toDateString(),
            'tanggal_selesai' => now()->subDay()->toDateString(),
            'total_harga' => 600000,
            'status_pesanan' => $status,
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'waktu_pesan' => now()->subDays(4),
        ]);
    }
}
