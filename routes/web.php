<?php

use App\Http\Controllers\AccountReactivationController;
use App\Http\Controllers\Admin\CarController as AdminCarController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\KatalogMobilController as AdminKatalogMobilController;
use App\Http\Controllers\Admin\KategoriMobilController as AdminKategoriMobilController;
use App\Http\Controllers\Admin\LaporanController as AdminLaporanController;
use App\Http\Controllers\Admin\LogActivityController as AdminLogActivityController;
use App\Http\Controllers\Admin\PemeliharaanController as AdminPemeliharaanController;
use App\Http\Controllers\Admin\PesanKontakController as AdminPesanKontakController;
use App\Http\Controllers\Admin\SesiChatAiController as AdminSesiChatAiController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Kasir\DashboardController as KasirDashboardController;
use App\Http\Controllers\Kasir\DokumenController as KasirDokumenController;
use App\Http\Controllers\Kasir\PaymentController as KasirPaymentController;
use App\Http\Controllers\Kasir\PembayaranController as KasirPembayaranController;
use App\Http\Controllers\Kasir\RefundController as KasirRefundController;
use App\Http\Controllers\Kasir\TransaksiController as KasirTransaksiController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SecureFileController;
use App\Http\Controllers\StaffSettingsController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Public Pages
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/cars', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/cars/{slug}', [CatalogController::class, 'show'])->name('catalog.show');

// Informative Pages
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
Route::post('/contact', [PageController::class, 'submitContact'])
    ->middleware('throttle:contact-form')
    ->name('contact.submit');
Route::get('/terms', [PageController::class, 'terms'])->name('terms');
Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');

// AI Chatbot API
Route::post('/ai-chat', [AiChatController::class, 'sendMessage'])
    ->middleware('throttle:ai-chat')
    ->name('ai-chat.send');

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login-ip')
        ->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:register')
        ->name('register.post');
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('forgot-password');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
        ->middleware('throttle:forgot-password')
        ->name('forgot-password.post');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:forgot-password')
        ->name('password.update');
    Route::get('/akun-nonaktif', [AccountReactivationController::class, 'showNotice'])->name('account.inactive');
    Route::post('/akun-nonaktif/kirim-ulang', [AccountReactivationController::class, 'resend'])->name('account.reactivate.resend');

    // Alur 2FA pra-sesi (wajib lolos sebelum Auth::login dijalankan)
    Route::get('/2fa/verifikasi', [TwoFactorController::class, 'showChallenge'])->name('two-factor.challenge');
    Route::post('/2fa/verifikasi', [TwoFactorController::class, 'verifyChallenge'])
        ->middleware('throttle:two-factor-verify')
        ->name('two-factor.challenge.verify');
    Route::post('/2fa/kirim-ulang', [TwoFactorController::class, 'resendEmailOtp'])->name('two-factor.resend');
    Route::get('/2fa/setup', [TwoFactorController::class, 'showSetup'])->name('two-factor.setup');
    Route::post('/2fa/setup', [TwoFactorController::class, 'confirmSetup'])
        ->middleware('throttle:two-factor-verify')
        ->name('two-factor.setup.confirm');
    Route::post('/2fa/batal', [TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
});

// Tautan aktivasi kembali akun nonaktif (di luar middleware guest agar tetap bisa diklik dari tab mana pun tanpa auto-login)
Route::get('/akun-nonaktif/aktivasi/{user}/{nonce}', [AccountReactivationController::class, 'verify'])
    ->whereNumber('user')
    ->name('account.reactivate.verify');

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Alur pemesanan khusus akun pelanggan (akun staf dikembalikan ke panelnya)
    Route::middleware('customer')->group(function () {
        // Customer Checkout Flow
        Route::get('/checkout/reverse-geocode', [CheckoutController::class, 'reverseGeocode'])
            ->middleware('throttle:reverse-geocode')
            ->name('checkout.reverse-geocode');
        Route::get('/checkout/{slug}', [CheckoutController::class, 'create'])->name('checkout.create');
        Route::post('/checkout/{slug}', [CheckoutController::class, 'store'])->name('checkout.store');

        // Customer Orders & Payment
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{id}/payment', [OrderController::class, 'payment'])->name('orders.payment');
        Route::post('/orders/{id}/payment', [OrderController::class, 'submitPayment'])->name('orders.payment.submit');
        Route::get('/orders/{id}/confirmed', [OrderController::class, 'confirmed'])->name('orders.confirmed');
        Route::get('/orders/{id}/receipt', [OrderController::class, 'receipt'])->name('orders.receipt');
        Route::post('/orders/{id}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');

        // Customer Profile & Document Verification
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

        // Customer In-App Notifications
        Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifikasi/baca-semua', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
        Route::post('/notifikasi/{id}/baca', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    });

    // Berkas pribadi (KTP/SIM & bukti bayar) hanya untuk pemilik atau staf
    Route::get('/berkas/dokumen/{userId}/{type}', [SecureFileController::class, 'document'])
        ->whereNumber('userId')->whereIn('type', ['ktp', 'sim'])->name('files.document');
    Route::get('/berkas/pembayaran/{paymentId}', [SecureFileController::class, 'paymentProof'])
        ->whereNumber('paymentId')->name('files.payment');
});

// Halaman tampilan 8 kode pemulihan 2FA sekali lihat setelah aktivasi TOTP staf
Route::middleware(['auth', 'role:kasir,admin'])
    ->get('/2fa/recovery-codes', [TwoFactorController::class, 'showRecoveryCodes'])
    ->name('two-factor.recovery-codes');

// Pengaturan akun staf (kasir & admin)
Route::middleware(['auth', 'role:kasir,admin'])->prefix('pengaturan')->name('staff.settings.')->group(function () {
    Route::get('/', [StaffSettingsController::class, 'edit'])->name('edit');
    Route::put('/profil', [StaffSettingsController::class, 'updateProfile'])->name('profile');
    Route::put('/kata-sandi', [StaffSettingsController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
    Route::delete('/sesi-lain', [StaffSettingsController::class, 'logoutOtherSessions'])->middleware('throttle:6,1')->name('sessions');
    Route::post('/2fa/recovery-codes', [StaffSettingsController::class, 'regenerateRecoveryCodes'])->middleware('throttle:6,1')->name('two-factor.recovery-codes');
    Route::post('/2fa/rotasi/mulai', [StaffSettingsController::class, 'startTotpRotation'])->middleware('throttle:6,1')->name('two-factor.rotate.start');
    Route::post('/2fa/rotasi/konfirmasi', [StaffSettingsController::class, 'confirmTotpRotation'])->middleware('throttle:6,1')->name('two-factor.rotate.confirm');
});

// Admin Panel (khusus role admin)
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        // 1. Dashboard Eksekutif Admin
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        // 2. CRUD Kategori Mobil
        Route::get('/kategori', [AdminKategoriMobilController::class, 'index'])->name('kategori.index');
        Route::post('/kategori', [AdminKategoriMobilController::class, 'store'])->name('kategori.store');
        Route::put('/kategori/{id}', [AdminKategoriMobilController::class, 'update'])->whereNumber('id')->name('kategori.update');
        Route::delete('/kategori/{id}', [AdminKategoriMobilController::class, 'destroy'])->whereNumber('id')->name('kategori.destroy');

        // 3. CRUD Katalog Armada Mobil (dengan Optimistic Locking `versi`)
        Route::get('/mobil', [AdminKatalogMobilController::class, 'index'])->name('mobil.index');
        Route::get('/mobil/create', [AdminKatalogMobilController::class, 'create'])->name('mobil.create');
        Route::post('/mobil', [AdminKatalogMobilController::class, 'store'])->name('mobil.store');
        Route::get('/mobil/{id}/edit', [AdminKatalogMobilController::class, 'edit'])->whereNumber('id')->name('mobil.edit');
        Route::put('/mobil/{id}', [AdminKatalogMobilController::class, 'update'])->whereNumber('id')->name('mobil.update');
        Route::delete('/mobil/{id}', [AdminKatalogMobilController::class, 'destroy'])->whereNumber('id')->name('mobil.destroy');

        // 4. CRUD Pemeliharaan / Servis Armada
        Route::get('/pemeliharaan', [AdminPemeliharaanController::class, 'index'])->name('pemeliharaan.index');
        Route::post('/pemeliharaan', [AdminPemeliharaanController::class, 'store'])->name('pemeliharaan.store');
        Route::put('/pemeliharaan/{id}/selesai', [AdminPemeliharaanController::class, 'complete'])->whereNumber('id')->name('pemeliharaan.complete');
        Route::delete('/pemeliharaan/{id}', [AdminPemeliharaanController::class, 'destroy'])->whereNumber('id')->name('pemeliharaan.destroy');

        // 5. CRUD Manajemen Pengguna & Staf (Admin, Kasir, Pelanggan)
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::get('/users/{id}/edit', [AdminUserController::class, 'edit'])->whereNumber('id')->name('users.edit');
        Route::put('/users/{id}', [AdminUserController::class, 'update'])->whereNumber('id')->name('users.update');
        Route::patch('/users/{id}/status', [AdminUserController::class, 'toggleStatus'])->whereNumber('id')->name('users.toggle-status');
        Route::post('/users/{id}/reset-2fa', [AdminUserController::class, 'resetTwoFactor'])->whereNumber('id')->name('users.reset-2fa');
        Route::delete('/users/{id}', [AdminUserController::class, 'destroy'])->whereNumber('id')->name('users.destroy');
        Route::post('/maintenance/run', [AdminUserController::class, 'runMaintenance'])->name('maintenance.run');

        // 6. Laporan Keuangan & Operasional (Filter Tanggal, Export CSV, & Cetak)
        Route::get('/laporan', [AdminLaporanController::class, 'index'])->name('laporan.index');
        Route::get('/laporan/export-csv', [AdminLaporanController::class, 'exportCsv'])->name('laporan.export-csv');
        Route::get('/laporan/cetak', [AdminLaporanController::class, 'print'])->name('laporan.print');

        // 7. Audit Log Aktivitas & Keamanan
        Route::get('/logs', [AdminLogActivityController::class, 'index'])->name('logs.index');

        // 8. Monitoring Sesi Chat AI
        Route::get('/chat-ai', [AdminSesiChatAiController::class, 'index'])->name('chat-ai.index');

        // 9. Kotak Masuk Pesan Kontak
        Route::get('/pesan-kontak', [AdminPesanKontakController::class, 'index'])->name('pesan-kontak.index');
        Route::patch('/pesan-kontak/{id}/status', [AdminPesanKontakController::class, 'updateStatus'])
            ->whereNumber('id')
            ->name('pesan-kontak.update-status');
        Route::delete('/pesan-kontak/{id}', [AdminPesanKontakController::class, 'destroy'])
            ->whereNumber('id')
            ->name('pesan-kontak.destroy');

        // Rute armada & aksi cepat pengguna eksisting (kompatibilitas UI & tes panel admin)
        Route::get('/armada', [AdminCarController::class, 'index'])->name('cars.index');
        Route::get('/armada/baru', [AdminCarController::class, 'create'])->name('cars.create');
        Route::post('/armada', [AdminCarController::class, 'store'])->name('cars.store');
        Route::get('/armada/{id}/ubah', [AdminCarController::class, 'edit'])->whereNumber('id')->name('cars.edit');
        Route::put('/armada/{id}', [AdminCarController::class, 'update'])->whereNumber('id')->name('cars.update');
        Route::patch('/pengguna/{id}/peran', [AdminUserController::class, 'updateRole'])->whereNumber('id')->name('users.role');
        Route::patch('/pengguna/{id}/dokumen', [AdminUserController::class, 'verifyDocument'])->whereNumber('id')->name('users.document');
    });

// Kasir Panel (kasir & admin)
Route::middleware(['auth', 'role:kasir,admin'])
    ->prefix('kasir')
    ->name('kasir.')
    ->group(function (): void {
        // 1. Dashboard Operasional Kasir
        Route::get('/', [KasirDashboardController::class, 'index'])->name('dashboard');

        // 2. Verifikasi Pembayaran
        Route::get('/pembayaran', [KasirPembayaranController::class, 'index'])->name('pembayaran.index');
        Route::post('/pembayaran/{id}/verify', [KasirPembayaranController::class, 'verify'])->whereNumber('id')->name('pembayaran.verify');

        // Rute pembayaran detail eksisting (kompatibilitas UI & tes panel kasir)
        Route::get('/payments', [KasirPaymentController::class, 'index'])->name('payments.index');
        Route::get('/pembayaran/{id}', [KasirPaymentController::class, 'show'])->whereNumber('id')->name('payments.show');
        Route::post('/pembayaran/{id}/terima', [KasirPaymentController::class, 'approve'])->whereNumber('id')->name('payments.approve');
        Route::post('/pembayaran/{id}/tolak', [KasirPaymentController::class, 'reject'])->whereNumber('id')->name('payments.reject');

        // 3. Manajemen Transaksi, Walk-in, Serah-Terima, & Pengembalian
        Route::get('/pelanggan/cari', [KasirTransaksiController::class, 'searchCustomers'])
            ->middleware('throttle:kasir-customer-search')
            ->name('pelanggan.search');
        Route::get('/transaksi', [KasirTransaksiController::class, 'index'])->name('transaksi.index');
        Route::get('/transaksi/create', [KasirTransaksiController::class, 'create'])->name('transaksi.create');
        Route::post('/transaksi', [KasirTransaksiController::class, 'store'])->name('transaksi.store');
        Route::get('/transaksi/{id}', [KasirTransaksiController::class, 'show'])->whereNumber('id')->name('transaksi.show');
        Route::post('/transaksi/{id}/serah-terima', [KasirTransaksiController::class, 'handover'])->whereNumber('id')->name('transaksi.handover');
        Route::post('/transaksi/{id}/pengembalian', [KasirTransaksiController::class, 'returnUnit'])->whereNumber('id')->name('transaksi.return');
        Route::post('/transaksi/{id}/reschedule', [KasirTransaksiController::class, 'reschedule'])->whereNumber('id')->name('transaksi.reschedule');
        Route::post('/transaksi/{id}/batal', [KasirTransaksiController::class, 'cancel'])->whereNumber('id')->name('transaksi.cancel');
        Route::get('/transaksi/{id}/kuitansi', [KasirTransaksiController::class, 'receipt'])->whereNumber('id')->name('transaksi.receipt');

        // 4. Proses Refund
        Route::get('/refund', [KasirRefundController::class, 'index'])->name('refund.index');
        Route::post('/refund/{id}/process', [KasirRefundController::class, 'process'])->whereNumber('id')->name('refund.process');

        // 5. Verifikasi Dokumen KTP & SIM Pelanggan
        Route::get('/dokumen', [KasirDokumenController::class, 'index'])->name('dokumen.index');
        Route::post('/dokumen/{id}/verify', [KasirDokumenController::class, 'verify'])->whereNumber('id')->name('dokumen.verify');
        Route::post('/dokumen/{id}/minta-upload-ulang', [KasirDokumenController::class, 'requestReupload'])
            ->whereNumber('id')
            ->name('dokumen.request-reupload');
    });
