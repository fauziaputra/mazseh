<?php

namespace Tests\Feature;

use App\Models\DocumentPelanggan;
use App\Models\User;
use App\Notifications\DocumentReuploadRequestedNotification;
use App\Notifications\DocumentVerificationStatusNotification;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerNotificationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Gambar PNG 1x1 valid.
     */
    private const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /**
     * Permintaan upload ulang oleh kasir mengirim notifikasi database, menampilkan banner global & badge header, serta menyiapkan tautan WA.
     */
    public function test_permintaan_upload_ulang_mengirim_notifikasi_in_app_banner_global_dan_tautan_whatsapp(): void
    {
        Storage::fake('local');

        $kasir = User::factory()->create(['role' => 'kasir', 'name' => 'Kasir Utama']);
        $customer = User::factory()->create([
            'role' => 'pelanggan',
            'phone' => '0812-3456-7890',
        ]);

        $dokumen = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => null,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(10),
            'files_purged_at' => now()->subDay(),
        ]);

        $alasan = 'SIM A sudah melewati masa berlaku, mohon unggah yang terbaru.';

        $response = $this->actingAs($kasir)
            ->post(route('kasir.dokumen.request-reupload', $dokumen->id_dokumen), [
                'catatan_verifikasi' => $alasan,
            ]);

        $response->assertRedirect()->assertSessionHas('success')->assertSessionHas('reupload_whatsapp');

        /** @var array{name: string, url: string} $waData */
        $waData = session('reupload_whatsapp');
        $this->assertSame($customer->name, $waData['name']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $waData['url']);

        $this->assertSame(1, $customer->unreadNotifications()->count());
        $notification = $customer->unreadNotifications()->firstOrFail();
        $this->assertSame(DocumentReuploadRequestedNotification::class, $notification->type);
        $this->assertSame('document_reupload_requested', $notification->data['type']);
        $this->assertSame('/profile#dokumen-identitas', $notification->data['url']);
        $this->assertSame($alasan, $notification->data['catatan']);

        // Pelanggan membuka Beranda & Pesanan Saya -> banner global + badge lonceng tampil
        $this->actingAs($customer)->get(route('home'))
            ->assertOk()
            ->assertSee('Staf Meminta Anda Mengunggah Ulang KTP')
            ->assertSee($alasan)
            ->assertSee('Unggah Ulang Sekarang')
            ->assertSee('Permintaan Unggah Ulang KTP');

        $this->actingAs($customer)->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Staf Meminta Anda Mengunggah Ulang KTP')
            ->assertSee($alasan);

        // Di halaman profil tidak menduplikasi banner global, tapi notice kuning profil tetap tampil
        $this->actingAs($customer)->get(route('profile.edit'))
            ->assertOk()
            ->assertDontSee('Staf Meminta Anda Mengunggah Ulang KTP')
            ->assertSee('Permintaan Upload Ulang dari Staf:')
            ->assertSee($alasan);
    }

    /**
     * Verifikasi dokumen (tolak & setujui) oleh kasir dan admin mengirim notifikasi in-app ke pelanggan.
     */
    public function test_verifikasi_dokumen_kasir_dan_admin_mengirim_notifikasi_in_app(): void
    {
        $kasir = User::factory()->create(['role' => 'kasir']);
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'pelanggan']);

        $dokumen = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => 'documents/ktp-notif.enc',
            'file_sim' => 'documents/sim-notif.enc',
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        // 1. Kasir menolak dokumen -> notifikasi ditolak + banner global merah muncul
        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.verify', $dokumen->id_dokumen), [
                'status_verifikasi' => 'ditolak',
                'catatan_verifikasi' => 'Foto SIM buram dan tidak terbaca.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, $customer->unreadNotifications()->count());
        $rejectNotif = $customer->unreadNotifications()->firstOrFail();
        $this->assertSame(DocumentVerificationStatusNotification::class, $rejectNotif->type);
        $this->assertSame('document_rejected', $rejectNotif->data['type']);

        $this->actingAs($customer)->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Dokumen KTP &amp; SIM Ditolak', false)
            ->assertSee('Foto SIM buram dan tidak terbaca.');

        // 2. Kasir menyetujui dokumen -> notifikasi disetujui + banner global hilang
        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.verify', $dokumen->id_dokumen), [
                'status_verifikasi' => 'disetujui',
                'catatan_verifikasi' => 'Dokumen jelas dan valid.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, $customer->unreadNotifications()->count());
        $approveNotif = $customer->notifications()->latest('created_at')->get()->firstWhere('data.type', 'document_verified');
        $this->assertNotNull($approveNotif);

        $this->actingAs($customer)->get(route('orders.index'))
            ->assertOk()
            ->assertDontSee('global-doc-banner')
            ->assertDontSee('Dokumen KTP &amp; SIM Ditolak — Perlu Unggah Ulang', false)
            ->assertSee('Dokumen KTP &amp; SIM Disetujui', false);

        // 3. Admin menyetujui dokumen pelanggan lain via panel admin -> notifikasi terkirim
        $customer2 = User::factory()->create(['role' => 'pelanggan']);
        DocumentPelanggan::create([
            'user_id' => $customer2->id,
            'file_ktp' => 'documents/ktp-admin.enc',
            'file_sim' => 'documents/sim-admin.enc',
            'status_verifikasi' => 'menunggu_validasi',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.users.document', $customer2->id), ['status' => 'disetujui'])
            ->assertRedirect();

        $this->assertSame(1, $customer2->unreadNotifications()->count());
        $this->assertSame('document_verified', $customer2->unreadNotifications()->firstOrFail()->data['type']);
    }

    /**
     * Pelanggan dapat melihat daftar notifikasi, menandai satu/semua dibaca, diarahkan ke tautan, dan terproteksi dari IDOR.
     */
    public function test_pelanggan_dapat_mengelola_notifikasi_dan_terproteksi_dari_idor(): void
    {
        $owner = User::factory()->create(['role' => 'pelanggan']);
        $otherCustomer = User::factory()->create(['role' => 'pelanggan']);
        $kasir = User::factory()->create(['role' => 'kasir']);

        $owner->notify(new DocumentReuploadRequestedNotification('KTP buram', 'Kasir A'));
        $owner->notify(new DocumentVerificationStatusNotification('disetujui', 'Terverifikasi'));

        // Tamu & staf ditolak masuk halaman notifikasi pelanggan
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
        $this->actingAs($kasir)->get(route('notifications.index'))->assertRedirect(route('kasir.dashboard'));

        // Pelanggan membuka halaman semua & belum dibaca
        $this->actingAs($owner)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Permintaan Unggah Ulang KTP')
            ->assertSee('Dokumen KTP &amp; SIM Disetujui', false);

        $this->actingAs($owner)->get(route('notifications.index', ['filter' => 'unread']))
            ->assertOk()
            ->assertSee('Tandai Semua Dibaca (2)');

        $firstNotif = $owner->unreadNotifications()->where('type', DocumentReuploadRequestedNotification::class)->firstOrFail();

        // Pelanggan lain mencoba menandai notifikasi milik owner -> 404 (anti-IDOR)
        $this->actingAs($otherCustomer)
            ->post(route('notifications.read', $firstNotif->id), ['open' => 1])
            ->assertNotFound();

        $this->assertTrue($firstNotif->fresh()->unread());

        // Pemilik membuka notifikasi dengan open=1 -> ditandai dibaca dan redirect ke /profile#dokumen-identitas
        $this->actingAs($owner)
            ->post(route('notifications.read', $firstNotif->id), ['open' => 1])
            ->assertRedirect('/profile#dokumen-identitas');

        $this->assertTrue($firstNotif->fresh()->read());
        $this->assertSame(1, $owner->unreadNotifications()->count());

        // Tandai semua sisa notifikasi dibaca
        $this->actingAs($owner)
            ->post(route('notifications.read-all'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, $owner->unreadNotifications()->count());
    }

    /**
     * Mengunggah ulang KTP/SIM lewat profil otomatis menandai notifikasi dokumen sebagai sudah dibaca dan menghapus banner global.
     */
    public function test_unggah_ulang_dokumen_otomatis_menandai_notifikasi_dokumen_sudah_dibaca(): void
    {
        Storage::fake('local');

        $kasir = User::factory()->create(['role' => 'kasir']);
        $customer = User::factory()->create(['role' => 'pelanggan', 'phone' => '081299998888']);

        $dokumen = DocumentPelanggan::create([
            'user_id' => $customer->id,
            'file_ktp' => null,
            'file_sim' => null,
            'status_verifikasi' => 'disetujui',
            'verified_at' => now()->subDays(9),
            'files_purged_at' => now()->subDay(),
        ]);

        $this->actingAs($kasir)
            ->post(route('kasir.dokumen.request-reupload', $dokumen->id_dokumen), [
                'catatan_verifikasi' => 'Mohon unggah ulang KTP terbaru.',
            ])
            ->assertRedirect();

        $this->assertSame(1, $customer->unreadNotifications()->count());

        // Pelanggan mengunggah foto KTP baru di profil
        $this->actingAs($customer)
            ->put(route('profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => '081299998888',
                'file_ktp' => UploadedFile::fake()->createWithContent('ktp-baru.png', base64_decode(self::TINY_PNG)),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $dokumen->refresh();
        $this->assertSame('menunggu_validasi', $dokumen->status_verifikasi);
        $this->assertNull($dokumen->catatan_verifikasi);
        $this->assertSame(0, $customer->unreadNotifications()->count());

        // Banner global di Beranda sudah hilang
        $this->actingAs($customer)->get(route('home'))
            ->assertOk()
            ->assertDontSee('Staf Meminta Anda Mengunggah Ulang KTP');
    }
}
