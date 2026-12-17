<?php

namespace Tests\Feature;

use App\Models\KatalogMobil;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Notifications\OrderPaymentNotification;
use App\Services\TransaksiService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentExpiryTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pastikan halaman checkout merender elemen live-update ringkasan sewa dan mempertahankan old input.
     */
    public function test_checkout_page_renders_live_booking_summary_hooks_and_old_input(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $start = now()->addDays(40)->format('Y-m-d');
        $end = now()->addDays(42)->format('Y-m-d');

        $response = $this->actingAs($user)
            ->withSession([
                '_old_input' => [
                    'start' => $start,
                    'end' => $end,
                    'waktu_ambil' => '13:30',
                    'opsi_pengemudi' => 'Dengan sopir',
                ],
            ])
            ->get(route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]));

        $response->assertOk();
        $response->assertSee('id="booking-summary"', false);
        $response->assertSee('data-daily-rate="350000"', false);
        $response->assertSee('data-driver-fee="200000"', false);
        $response->assertSee('id="summary-grand-total"', false);
        $response->assertSee('id="conf-schedule"', false);
        $response->assertSee('id="conf-total"', false);
        $response->assertSee('13:30 WIB');
        $response->assertSee('Rp1.100.000');
    }

    /**
     * Pastikan checkout menetapkan batas_bayar_at sesuai konfigurasi, sedangkan walk-in langsung lunas bernilai null.
     */
    public function test_checkout_sets_payment_deadline(): void
    {
        $this->freezeTime();
        config()->set('mazseh.payment_expiry_hours', 12);

        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $start = now()->addDays(45)->format('Y-m-d');
        $end = now()->addDays(47)->format('Y-m-d');

        $this->actingAs($user)->post(route('checkout.store', $car->slug), [
            'start' => $start,
            'end' => $end,
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'name' => $user->name,
            'phone' => '081234567890',
            'sim_number' => 'SIM-A-33740123456',
        ])->assertRedirect();

        $transaksi = Transaksi::where('user_id', $user->id)
            ->where('id_mobil', $car->id_mobil)
            ->where('tanggal_mulai', $start)
            ->firstOrFail();

        $this->assertNotNull($transaksi->batas_bayar_at);
        $this->assertSame(
            now()->addHours(12)->timestamp,
            $transaksi->batas_bayar_at->timestamp
        );
        $this->assertTrue($transaksi->hasActivePaymentDeadline());
        $this->assertFalse($transaksi->isPaymentExpired());

        $this->actingAs($user)
            ->get(route('orders.payment', $transaksi->id_transaksi))
            ->assertOk()
            ->assertSee('id="payment-countdown"', false)
            ->assertSee('Selesaikan pembayaran sebelum');

        // Walk-in langsung lunas tidak boleh memiliki batas_bayar_at
        $walkIn = app(TransaksiService::class)->createBooking($user, $car, [
            'start' => now()->addDays(49)->format('Y-m-d'),
            'end' => now()->addDays(50)->format('Y-m-d'),
            'langsung_lunas' => true,
            'metode_pembayaran' => 'Tunai di kasir',
        ], $kasir->id);

        $this->assertNull($walkIn->batas_bayar_at);
        $this->assertFalse($walkIn->hasActivePaymentDeadline());
    }

    /**
     * Pastikan pesanan kedaluwarsa tanpa konfirmasi bayar dibatalkan oleh command dan unit kembali tersedia.
     */
    public function test_overdue_unpaid_order_is_expired_by_command_and_releases_car(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'agya')->firstOrFail();

        $start = now()->addDays(55)->format('Y-m-d');
        $end = now()->addDays(57)->format('Y-m-d');

        $order = $this->createOrderWithPayment($user, $car, $start, $end, [
            'batas_bayar_at' => now()->subMinute(),
        ]);

        // Bahkan sebelum command dijalankan, pengecekan jadwal sudah mengabaikan pesanan kedaluwarsa
        $this->assertTrue($car->isAvailableForDates($start, $end));

        $this->artisan('mazseh:expire-unpaid-orders')->assertSuccessful();

        $order->refresh();
        $this->assertSame('dibatalkan', $order->status_pesanan);
        $this->assertSame(Transaksi::AUTO_EXPIRE_REASON, $order->alasan_batal);
        $this->assertNotNull($order->waktu_selesai);
        $this->assertTrue($car->isAvailableForDates($start, $end));
    }

    /**
     * Pastikan pesanan yang sudah dikirim bukti bayar (menunggu verifikasi kasir) tidak pernah dibatalkan otomatis.
     */
    public function test_awaiting_verification_order_is_never_auto_expired(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        $start = now()->addDays(60)->format('Y-m-d');
        $end = now()->addDays(62)->format('Y-m-d');

        $order = $this->createOrderWithPayment($user, $car, $start, $end, [
            'batas_bayar_at' => now()->subHours(2),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHours(3),
            'referensi_pembayaran' => 'TRX-AWAIT-001',
        ]);

        $this->assertTrue($order->pembayaran->isAwaitingVerification());
        $this->assertFalse($order->isPaymentExpired());
        $this->assertFalse($car->isAvailableForDates($start, $end));

        $this->artisan('mazseh:expire-unpaid-orders')->assertSuccessful();

        $this->assertSame('menunggu_pembayaran', $order->fresh()->status_pesanan);
        $this->assertFalse(app(TransaksiService::class)->expireOrderIfOverdue($order));
        $this->assertFalse($car->isAvailableForDates($start, $end));
    }

    /**
     * Pastikan opsi --dry-run tidak mengubah status pesanan di database.
     */
    public function test_dry_run_does_not_mutate_database(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'zenix')->firstOrFail();

        $start = now()->addDays(65)->format('Y-m-d');
        $end = now()->addDays(67)->format('Y-m-d');

        $order = $this->createOrderWithPayment($user, $car, $start, $end, [
            'batas_bayar_at' => now()->subMinutes(10),
        ]);

        $this->artisan('mazseh:expire-unpaid-orders', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('menunggu_pembayaran', $order->fresh()->status_pesanan);
    }

    /**
     * Pastikan pengiriman pembayaran pada pesanan kedaluwarsa membatalkan pesanan dan menolak pembayaran.
     */
    public function test_submitting_payment_on_expired_order_cancels_order_and_blocks_payment(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();

        $start = now()->addDays(70)->format('Y-m-d');
        $end = now()->addDays(72)->format('Y-m-d');

        $order = $this->createOrderWithPayment($user, $car, $start, $end, [
            'batas_bayar_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($user)
            ->post(route('orders.payment.submit', $order->id_transaksi), [
                'metode_pembayaran' => 'Transfer bank',
                'referensi_pembayaran' => 'TRX-LATE-001',
            ])
            ->assertRedirect(route('orders.show', $order->id_transaksi))
            ->assertSessionHas('error');

        $order->refresh();
        $this->assertSame('dibatalkan', $order->status_pesanan);
        $this->assertSame(Transaksi::AUTO_EXPIRE_REASON, $order->alasan_batal);
        $this->assertNull($order->pembayaran->fresh()->waktu_bayar);
    }

    /**
     * Pastikan penolakan bukti bayar oleh kasir memperpanjang batas_bayar_at pada kedua jalur verifikasi.
     */
    public function test_rejecting_payment_extends_payment_deadline(): void
    {
        $this->freezeTime();
        config()->set('mazseh.payment_expiry_hours', 12);

        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $kasir = User::where('email', 'kasir@mazseh.demo')->firstOrFail();
        $car = KatalogMobil::where('slug', 'agya')->firstOrFail();

        // Jalur 1: TransaksiService::verifyPayment(..., false)
        $orderOne = $this->createOrderWithPayment($user, $car, now()->addDays(75)->format('Y-m-d'), now()->addDays(77)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subHour(),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHours(2),
        ]);

        app(TransaksiService::class)->verifyPayment($orderOne->pembayaran, $kasir, false, 'Bukti transfer buram.');

        $orderOne->refresh();
        $this->assertSame('gagal', $orderOne->pembayaran->fresh()->status_pembayaran);
        $this->assertSame(now()->addHours(12)->timestamp, $orderOne->batas_bayar_at->timestamp);
        $this->assertTrue($orderOne->hasActivePaymentDeadline());
        $this->assertFalse($orderOne->isPaymentExpired());

        // Jalur 2: Kasir\PaymentController::reject
        $orderTwo = $this->createOrderWithPayment($user, $car, now()->addDays(80)->format('Y-m-d'), now()->addDays(82)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subHour(),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHours(2),
        ]);

        $this->actingAs($kasir)
            ->post(route('kasir.payments.reject', $orderTwo->pembayaran->id_pembayaran), [
                'catatan_kasir' => 'Nominal tidak sesuai tagihan.',
            ])
            ->assertRedirect(route('kasir.payments.show', $orderTwo->pembayaran->id_pembayaran));

        $orderTwo->refresh();
        $this->assertSame('gagal', $orderTwo->pembayaran->fresh()->status_pembayaran);
        $this->assertSame(now()->addHours(12)->timestamp, $orderTwo->batas_bayar_at->timestamp);
    }

    /**
     * Pastikan pesanan kedaluwarsa otomatis dibatalkan saat membuka daftar pesanan dan saat ada booking baru di tanggal sama.
     */
    public function test_lazy_expire_cancels_on_order_index_and_allows_rebooking(): void
    {
        $user = User::where('email', 'pelanggan@mazseh.demo')->firstOrFail();
        $otherUser = User::where('email', 'budi@gmail.com')->firstOrFail();
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        $start = now()->addDays(85)->format('Y-m-d');
        $end = now()->addDays(87)->format('Y-m-d');

        $expiredOrder = $this->createOrderWithPayment($user, $car, $start, $end, [
            'batas_bayar_at' => now()->subMinutes(15),
        ]);

        // Pelanggan lain dapat langsung memesan rentang tanggal yang sama dan memicu pembersihan pesanan lama
        $newOrder = app(TransaksiService::class)->createBooking($otherUser, $car, [
            'start' => $start,
            'end' => $end,
        ]);

        $this->assertSame('dibatalkan', $expiredOrder->fresh()->status_pesanan);
        $this->assertSame('menunggu_pembayaran', $newOrder->status_pesanan);

        // Pesanan overdue lainnya dibatalkan otomatis saat pelanggan membuka GET /orders
        $secondExpired = $this->createOrderWithPayment($user, $car, now()->addDays(90)->format('Y-m-d'), now()->addDays(91)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subMinutes(3),
        ]);

        $this->actingAs($user)->get(route('orders.index'))->assertOk();
        $this->assertSame('dibatalkan', $secondExpired->fresh()->status_pesanan);
    }

    /**
     * Pastikan booking belum dibayar mengirim notifikasi in-app dan otomatis terbaca saat konfirmasi bayar dikirim atau dibatalkan.
     */
    public function test_pending_payment_notification_sent_and_auto_marked_read(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $car = KatalogMobil::where('slug', 'avanza')->firstOrFail();
        $service = app(TransaksiService::class);

        $order = $service->createBooking($customer, $car, [
            'start' => now()->addDays(95)->format('Y-m-d'),
            'end' => now()->addDays(97)->format('Y-m-d'),
        ]);

        $this->assertSame(1, $customer->unreadNotifications()->count());
        $pendingNotif = $customer->unreadNotifications()->firstOrFail();
        $this->assertSame(OrderPaymentNotification::class, $pendingNotif->type);
        $this->assertSame(OrderPaymentNotification::TYPE_PAYMENT_PENDING, $pendingNotif->data['type']);
        $this->assertSame('/orders/'.$order->id_transaksi.'/payment', $pendingNotif->data['url']);

        // Walk-in langsung lunas tidak mengirim notifikasi menunggu pembayaran
        $service->createBooking($customer, $car, [
            'start' => now()->addDays(99)->format('Y-m-d'),
            'end' => now()->addDays(100)->format('Y-m-d'),
            'langsung_lunas' => true,
            'metode_pembayaran' => 'Tunai di kasir',
        ], $kasir->id);
        $this->assertSame(1, $customer->unreadNotifications()->count());

        // Halaman notifikasi menampilkan notifikasi dengan tombol Bayar Sekarang
        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee("Menunggu Pembayaran ({$order->kode_booking})")
            ->assertSee('Bayar Sekarang');

        // Saat pelanggan mengirim konfirmasi pembayaran, notifikasi menunggu bayar otomatis terbaca
        $this->actingAs($customer)
            ->post(route('orders.payment.submit', $order->id_transaksi), [
                'metode_pembayaran' => 'Transfer bank',
                'referensi_pembayaran' => 'TRX-NOTIF-001',
            ])
            ->assertRedirect(route('orders.confirmed', $order->id_transaksi));

        $this->assertSame(0, $customer->unreadNotifications()->count());

        // Pesanan baru yang dibatalkan pelanggan juga otomatis menandai notifikasi bayar terbaca
        $cancelledOrder = $service->createBooking($customer, $car, [
            'start' => now()->addDays(102)->format('Y-m-d'),
            'end' => now()->addDays(103)->format('Y-m-d'),
        ]);
        $this->assertSame(1, $customer->unreadNotifications()->count());
        $service->cancelOrder($cancelledOrder, 'Batal berangkat', $customer);
        $this->assertSame(0, $customer->unreadNotifications()->count());
    }

    /**
     * Pastikan pengingat pembayaran hanya dikirim sekali saat sisa waktu masuk jendela pengingat dan tidak untuk pesanan menunggu verifikasi.
     */
    public function test_payment_reminder_sent_once_within_window_and_skips_ineligible_orders(): void
    {
        $this->freezeTime();
        config()->set('mazseh.payment_expiry_hours', 12);
        config()->set('mazseh.payment_reminder_hours', 2);

        $customer = User::factory()->create(['role' => 'pelanggan']);
        $car = KatalogMobil::where('slug', 'agya')->firstOrFail();

        // 1. Layak dikirim pengingat (sisa 90 menit <= 2 jam)
        $dueOrder = $this->createOrderWithPayment($customer, $car, now()->addDays(105)->format('Y-m-d'), now()->addDays(107)->format('Y-m-d'), [
            'batas_bayar_at' => now()->addMinutes(90),
        ]);
        $customer->notify(new OrderPaymentNotification($dueOrder->load('mobil'), OrderPaymentNotification::TYPE_PAYMENT_PENDING));

        // 2. Belum waktunya (sisa 5 jam > 2 jam)
        $farOrder = $this->createOrderWithPayment($customer, $car, now()->addDays(109)->format('Y-m-d'), now()->addDays(110)->format('Y-m-d'), [
            'batas_bayar_at' => now()->addHours(5),
        ]);

        // 3. Sudah kirim konfirmasi bayar (menunggu verifikasi kasir) -> tidak boleh diingatkan
        $awaitingOrder = $this->createOrderWithPayment($customer, $car, now()->addDays(112)->format('Y-m-d'), now()->addDays(113)->format('Y-m-d'), [
            'batas_bayar_at' => now()->addMinutes(45),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHour(),
        ]);

        // Dry-run tidak mengubah database
        $this->artisan('mazseh:expire-unpaid-orders', ['--dry-run' => true])->assertSuccessful();
        $this->assertNull($dueOrder->fresh()->pengingat_bayar_at);

        // Eksekusi pertama: hanya dueOrder yang dikirimi pengingat, notifikasi pending lamanya ditandai terbaca
        $this->artisan('mazseh:expire-unpaid-orders')->assertSuccessful();

        $this->assertNotNull($dueOrder->fresh()->pengingat_bayar_at);
        $this->assertNull($farOrder->fresh()->pengingat_bayar_at);
        $this->assertNull($awaitingOrder->fresh()->pengingat_bayar_at);

        $unread = $customer->unreadNotifications()->get();
        $this->assertCount(1, $unread);
        $this->assertSame(OrderPaymentNotification::TYPE_PAYMENT_REMINDER, $unread->first()->data['type']);
        $this->assertSame($dueOrder->id_transaksi, $unread->first()->data['transaksi_id']);

        // Eksekusi kedua tidak mengirim pengingat duplikat
        $this->artisan('mazseh:expire-unpaid-orders')->assertSuccessful();
        $this->assertSame(
            1,
            $customer->notifications()->where('type', OrderPaymentNotification::class)->get()
                ->where('data.type', OrderPaymentNotification::TYPE_PAYMENT_REMINDER)
                ->count()
        );

        // Lazy reminder saat pelanggan membuka /notifikasi
        $lazyCustomer = User::factory()->create(['role' => 'pelanggan']);
        $lazyOrder = $this->createOrderWithPayment($lazyCustomer, $car, now()->addDays(115)->format('Y-m-d'), now()->addDays(116)->format('Y-m-d'), [
            'batas_bayar_at' => now()->addMinutes(60),
        ]);

        $this->actingAs($lazyCustomer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Pengingat')
            ->assertSee("Segera Selesaikan Pembayaran ({$lazyOrder->kode_booking})");
        $this->assertNotNull($lazyOrder->fresh()->pengingat_bayar_at);
    }

    /**
     * Pastikan pesanan kedaluwarsa dan penolakan kasir mengirim notifikasi, serta penolakan mereset penanda pengingat.
     */
    public function test_expired_and_rejected_orders_notify_customer_and_reset_reminder_flag(): void
    {
        $customer = User::factory()->create(['role' => 'pelanggan']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $car = KatalogMobil::where('slug', 'fortuner')->firstOrFail();

        // 1. Pesanan kedaluwarsa -> notifikasi lama terbaca, notifikasi kedaluwarsa terkirim dengan label Kedaluwarsa
        $expiredOrder = $this->createOrderWithPayment($customer, $car, now()->addDays(120)->format('Y-m-d'), now()->addDays(122)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subMinutes(5),
        ]);
        $customer->notify(new OrderPaymentNotification($expiredOrder->load('mobil'), OrderPaymentNotification::TYPE_PAYMENT_REMINDER));

        $this->artisan('mazseh:expire-unpaid-orders')->assertSuccessful();

        $unread = $customer->unreadNotifications()->get();
        $this->assertCount(1, $unread);
        $this->assertSame(OrderPaymentNotification::TYPE_PAYMENT_EXPIRED, $unread->first()->data['type']);

        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Kedaluwarsa')
            ->assertSee("Pesanan Dibatalkan Otomatis ({$expiredOrder->kode_booking})");

        // 2. Penolakan kasir (via PaymentController::reject & TransaksiService::verifyPayment) mereset pengingat_bayar_at & mengirim notifikasi ditolak
        $rejectedCustomer = User::factory()->create(['role' => 'pelanggan']);
        $orderOne = $this->createOrderWithPayment($rejectedCustomer, $car, now()->addDays(125)->format('Y-m-d'), now()->addDays(126)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subHour(),
            'pengingat_bayar_at' => now()->subHours(2),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHours(2),
        ]);

        app(TransaksiService::class)->verifyPayment($orderOne->pembayaran, $kasir, false, 'Nominal kurang Rp50.000.');
        $this->assertNull($orderOne->fresh()->pengingat_bayar_at);
        $this->assertSame(
            OrderPaymentNotification::TYPE_PAYMENT_REJECTED,
            $rejectedCustomer->unreadNotifications()->firstOrFail()->data['type']
        );

        $orderTwo = $this->createOrderWithPayment($rejectedCustomer, $car, now()->addDays(128)->format('Y-m-d'), now()->addDays(129)->format('Y-m-d'), [
            'batas_bayar_at' => now()->subHour(),
            'pengingat_bayar_at' => now()->subHours(2),
        ], [
            'status_pembayaran' => 'pending',
            'waktu_bayar' => now()->subHours(2),
        ]);

        $this->actingAs($kasir)
            ->post(route('kasir.payments.reject', $orderTwo->pembayaran->id_pembayaran), [
                'catatan_kasir' => 'Bukti tidak terbaca.',
            ])
            ->assertRedirect();

        $this->assertNull($orderTwo->fresh()->pengingat_bayar_at);
        $this->assertSame(2, $rejectedCustomer->unreadNotifications()->count());

        // 3. Saat kasir menyetujui pembayaran via PaymentController::approve, notifikasi menunggu bayar otomatis terbaca
        $approveCustomer = User::factory()->create(['role' => 'pelanggan']);
        $approveOrder = app(TransaksiService::class)->createBooking($approveCustomer, $car, [
            'start' => now()->addDays(131)->format('Y-m-d'),
            'end' => now()->addDays(132)->format('Y-m-d'),
        ]);
        $this->assertSame(1, $approveCustomer->unreadNotifications()->count());

        $this->actingAs($kasir)
            ->post(route('kasir.payments.approve', $approveOrder->pembayaran->id_pembayaran), [
                'metode_pembayaran' => 'Transfer bank',
                'referensi_pembayaran' => 'TRF-OK-123',
            ])
            ->assertRedirect();

        $this->assertSame(0, $approveCustomer->unreadNotifications()->count());
    }

    /**
     * Helper membuat transaksi dan record pembayaran awal untuk skenario uji.
     *
     * @param  array<string, mixed>  $orderOverrides
     * @param  array<string, mixed>  $paymentOverrides
     */
    private function createOrderWithPayment(
        User $user,
        KatalogMobil $car,
        string $start,
        string $end,
        array $orderOverrides = [],
        array $paymentOverrides = []
    ): Transaksi {
        $order = Transaksi::create(array_merge([
            'user_id' => $user->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-T'.strtoupper(Str::random(5)),
            'tanggal_mulai' => $start,
            'tanggal_selesai' => $end,
            'waktu_ambil' => '09:00',
            'opsi_pengemudi' => 'Lepas kunci',
            'metode_pengambilan' => 'Ambil di pool MAZSEH',
            'titik_jemput' => 'Pool MAZSEH Klaten',
            'total_harga' => (float) $car->harga_sewa * 2,
            'status_pesanan' => 'menunggu_pembayaran',
            'waktu_pesan' => now()->subHours(13),
            'batas_bayar_at' => now()->addHours(12),
        ], $orderOverrides));

        Pembayaran::create(array_merge([
            'id_transaksi' => $order->id_transaksi,
            'jumlah_bayar' => $order->total_harga,
            'status_pembayaran' => 'pending',
            'metode_pembayaran' => 'Transfer bank',
            'waktu_bayar' => null,
        ], $paymentOverrides));

        return $order->load('pembayaran');
    }
}
