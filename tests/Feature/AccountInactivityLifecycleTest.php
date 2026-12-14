<?php

namespace Tests\Feature;

use App\Mail\AccountDeactivatedMail;
use App\Mail\AccountInactivityWarningMail;
use App\Mail\AccountReactivationMail;
use App\Mail\TwoFactorEmailOtpMail;
use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Models\LogActivity;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AccountInactivityLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Aktivitas terakhir tercatat saat registrasi, login (sekaligus reset peringatan), dan di-throttle 30 menit di middleware.
     */
    public function test_aktivitas_tercatat_saat_register_login_dan_dithrottle_30_menit_di_middleware(): void
    {
        // Kolom siklus hidup & keamanan tidak boleh mass-assignable dan reactivation_nonce wajib disembunyikan
        $massAssigned = User::create([
            'name' => 'Mass Assign Guard',
            'email' => 'mass-guard-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => 'Rahasia123',
            'role' => 'admin',
            'last_activity_at' => now()->subDays(99),
            'deactivated_at' => now(),
            'deactivation_reason' => 'inactivity',
            'inactivity_warning_sent_at' => now(),
            'reactivation_nonce' => 'secret-nonce',
        ]);

        $freshMassAssigned = $massAssigned->fresh();
        $this->assertSame('pelanggan', $freshMassAssigned->role);
        $this->assertNull($freshMassAssigned->last_activity_at);
        $this->assertNull($freshMassAssigned->deactivated_at);
        $this->assertNull($freshMassAssigned->deactivation_reason);
        $this->assertNull($freshMassAssigned->inactivity_warning_sent_at);
        $this->assertNull($freshMassAssigned->reactivation_nonce);

        $freshMassAssigned->forceFill(['reactivation_nonce' => 'rahasia-hidden-nonce'])->save();
        $this->assertArrayNotHasKey('reactivation_nonce', $freshMassAssigned->fresh()->toArray());

        // 1. Registrasi otomatis mengisi last_activity_at
        $registerEmail = 'reg-aktif-'.Str::lower(Str::random(6)).'@mazseh.test';

        $this->post(route('register.post'), [
            'name' => 'Pelanggan Baru Aktif',
            'email' => $registerEmail,
            'phone' => '081234567890',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
            'consent' => '1',
        ])->assertRedirect(route('login'));

        $registered = User::where('email', $registerEmail)->firstOrFail();
        $this->assertNotNull($registered->last_activity_at);

        // 2. Login memperbarui last_activity_at dan mereset inactivity_warning_sent_at
        $registered->forceFill([
            'last_activity_at' => now()->subDays(25),
            'inactivity_warning_sent_at' => now()->subDays(2),
        ])->save();

        $this->completePelangganEmailOtpLogin($registerEmail, 'Rahasia123')
            ->assertRedirect(route('home'));

        $registered->refresh();
        $this->assertTrue($registered->last_activity_at->greaterThan(now()->subMinute()));
        $this->assertNull($registered->inactivity_warning_sent_at);

        // 3. Middleware melakukan throttle selama 30 menit (5 menit lalu tidak diperbarui)
        $fiveMinutesAgo = now()->subMinutes(5)->startOfSecond();
        $registered->timestamps = false;
        $registered->forceFill(['last_activity_at' => $fiveMinutesAgo])->saveQuietly();
        $registered->timestamps = true;

        $this->actingAs($registered)->get(route('profile.edit'))->assertOk();
        $this->assertTrue($registered->fresh()->last_activity_at->equalTo($fiveMinutesAgo));

        // 4. Ketika > 30 menit lalu (40 menit), middleware memperbarui last_activity_at
        $fortyMinutesAgo = now()->subMinutes(40)->startOfSecond();
        $registered->timestamps = false;
        $registered->forceFill(['last_activity_at' => $fortyMinutesAgo])->saveQuietly();
        $registered->timestamps = true;

        $this->actingAs($registered->fresh())->get(route('profile.edit'))->assertOk();
        $this->assertTrue($registered->fresh()->last_activity_at->greaterThan(now()->subMinute()));
    }

    /**
     * Scheduler mengirim peringatan H-7 satu kali saja, menonaktifkan akun di hari ke-30, menghapus sesi, dan mendukung dry-run.
     */
    public function test_scheduler_mengirim_peringatan_h7_sekali_saja_dan_menonaktifkan_pada_hari_ke_30(): void
    {
        Mail::fake();

        $pelangganA = User::factory()->create([
            'role' => 'pelanggan',
            'email' => 'warn-h7-'.Str::lower(Str::random(6)).'@mazseh.test',
        ]);
        $pelangganA->forceFill([
            'last_activity_at' => now()->subDays(24),
            'inactivity_warning_sent_at' => null,
            'deactivated_at' => null,
        ])->save();

        $pelangganB = User::factory()->create([
            'role' => 'pelanggan',
            'email' => 'deact-30-'.Str::lower(Str::random(6)).'@mazseh.test',
        ]);
        $pelangganB->forceFill([
            'last_activity_at' => now()->subDays(31),
            'deactivated_at' => null,
        ])->save();

        $sessionId = 'sess-'.Str::random(32);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => $sessionId,
                'user_id' => $pelangganB->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('test'),
                'last_activity' => now()->timestamp,
            ]);
        }

        // 1. Dry-run tidak mengubah database dan tidak mengirim email
        $this->artisan('mazseh:process-inactive-users', ['--dry-run' => true])->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertNull($pelangganA->fresh()->inactivity_warning_sent_at);
        $this->assertNull($pelangganA->fresh()->deactivated_at);
        $this->assertNull($pelangganB->fresh()->deactivated_at);

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $pelangganB->id]);
        }

        // 2. Eksekusi nyata pertama: A mendapat peringatan H-7, B dinonaktifkan + sesi dihapus + email terkirim
        $this->artisan('mazseh:process-inactive-users')->assertSuccessful();

        $pelangganA->refresh();
        $pelangganB->refresh();

        $this->assertNotNull($pelangganA->inactivity_warning_sent_at);
        $this->assertNull($pelangganA->deactivated_at);

        Mail::assertSent(AccountInactivityWarningMail::class, function (AccountInactivityWarningMail $mail) use ($pelangganA): bool {
            return $mail->hasTo($pelangganA->email) && $mail->daysRemaining === 7;
        });

        $this->assertNotNull($pelangganB->deactivated_at);
        $this->assertSame(AccountLifecycleService::REASON_INACTIVITY, $pelangganB->deactivation_reason);

        Mail::assertSent(AccountDeactivatedMail::class, function (AccountDeactivatedMail $mail) use ($pelangganB): bool {
            return $mail->hasTo($pelangganB->email);
        });

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        }

        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'users')
                ->where('jenis_aksi', 'SYSTEM_MAINTENANCE')
                ->where('keterangan', 'like', "%{$pelangganA->email}%")
                ->exists()
        );
        $this->assertTrue(
            LogActivity::where('tabel_terdampak', 'users')
                ->where('jenis_aksi', 'SYSTEM_MAINTENANCE')
                ->where('keterangan', 'like', "%{$pelangganB->email}%")
                ->exists()
        );

        // 3. Eksekusi kedua: email peringatan tidak terkirim ulang untuk A dan B tidak diproses ulang
        Mail::fake();
        $this->artisan('mazseh:process-inactive-users')->assertSuccessful();

        Mail::assertNotSent(AccountInactivityWarningMail::class, function (AccountInactivityWarningMail $mail) use ($pelangganA): bool {
            return $mail->hasTo($pelangganA->email);
        });
        Mail::assertNotSent(AccountDeactivatedMail::class, function (AccountDeactivatedMail $mail) use ($pelangganB): bool {
            return $mail->hasTo($pelangganB->email);
        });
    }

    /**
     * Scheduler tidak pernah menonaktifkan atau memperingatkan admin, kasir, maupun pelanggan dengan transaksi aktif.
     */
    public function test_scheduler_tidak_menonaktifkan_admin_kasir_atau_pelanggan_dengan_transaksi_aktif(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $admin->forceFill(['last_activity_at' => now()->subDays(60)])->save();

        $kasir = User::factory()->create(['role' => 'kasir']);
        $kasir->forceFill(['last_activity_at' => now()->subDays(60)])->save();

        $car = $this->createCar();

        $pelangganC = User::factory()->create(['role' => 'pelanggan']);
        $pelangganC->forceFill(['last_activity_at' => now()->subDays(40)])->save();

        Transaksi::create([
            'user_id' => $pelangganC->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-ACT'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(2)->toDateString(),
            'total_harga' => 900000,
            'status_pesanan' => 'sedang_disewa',
            'waktu_pesan' => now()->subDays(2),
        ]);

        $pelangganD = User::factory()->create(['role' => 'pelanggan']);
        $pelangganD->forceFill(['last_activity_at' => now()->subDays(25)])->save();

        Transaksi::create([
            'user_id' => $pelangganD->id,
            'id_mobil' => $car->id_mobil,
            'kode_booking' => 'MZS-CNF'.Str::upper(Str::random(4)),
            'tanggal_mulai' => now()->addDay()->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
            'total_harga' => 600000,
            'status_pesanan' => 'dikonfirmasi',
            'waktu_pesan' => now()->subDay(),
        ]);

        $this->artisan('mazseh:process-inactive-users')->assertSuccessful();

        foreach ([$admin, $kasir, $pelangganC, $pelangganD] as $protectedUser) {
            $protectedUser->refresh();
            $this->assertNull($protectedUser->deactivated_at);
            $this->assertNull($protectedUser->inactivity_warning_sent_at);

            Mail::assertNotSent(AccountInactivityWarningMail::class, function (AccountInactivityWarningMail $mail) use ($protectedUser): bool {
                return $mail->hasTo($protectedUser->email);
            });
            Mail::assertNotSent(AccountDeactivatedMail::class, function (AccountDeactivatedMail $mail) use ($protectedUser): bool {
                return $mail->hasTo($protectedUser->email);
            });
        }
    }

    /**
     * Login akun nonaktif (inactivity) tetap guest, kirim Signed URL sekali pakai, rate limit resend, dan kembali ke login setelah aktivasi.
     */
    public function test_login_akun_nonaktif_inactivity_mengirim_signed_url_sekali_pakai_dan_kembali_ke_login(): void
    {
        Mail::fake();

        $email = 'pelanggan-inaktif-'.Str::lower(Str::random(6)).'@mazseh.test';
        $pelanggan = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $email,
            'password' => Hash::make('Rahasia123'),
        ]);
        $pelanggan->forceFill([
            'last_activity_at' => now()->subDays(35),
            'deactivated_at' => now()->subDay(),
            'deactivation_reason' => AccountLifecycleService::REASON_INACTIVITY,
        ])->save();

        RateLimiter::clear('reactivation-send|'.$pelanggan->id);

        // 1. Login kredensial benar pada akun nonaktif (inactivity) -> tidak login, kirim Signed URL, redirect /akun-nonaktif
        $loginResponse = $this->post(route('login.post'), [
            'email' => $email,
            'password' => 'Rahasia123',
        ]);

        $this->assertGuest();
        $loginResponse->assertRedirect(route('account.inactive'));
        $loginResponse->assertSessionHas('status');

        $reactivationUrl = null;
        Mail::assertSent(AccountReactivationMail::class, function (AccountReactivationMail $mail) use ($pelanggan, &$reactivationUrl): bool {
            if ($mail->hasTo($pelanggan->email)) {
                $reactivationUrl = $mail->reactivationUrl;

                return true;
            }

            return false;
        });

        $this->assertNotNull($reactivationUrl);

        // 2. Halaman /akun-nonaktif tampil 200 OK dengan email tersamar
        $maskedEmail = app(AccountLifecycleService::class)->maskEmail($email);
        $this->get(route('account.inactive'))
            ->assertOk()
            ->assertSee($maskedEmail);

        // 3. Kirim ulang segera terkena rate limit 60 detik (flash error)
        $this->from(route('account.inactive'))
            ->post(route('account.reactivate.resend'))
            ->assertRedirect(route('account.inactive'))
            ->assertSessionHas('error');

        // 4. Tautan yang dimodifikasi ditolak dengan pesan ramah di /login
        $this->get($reactivationUrl.'tampered')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');
        $this->assertTrue($pelanggan->fresh()->isDeactivatedForInactivity());

        // 5. Klik tautan valid -> akun aktif kembali, tetap guest (siap 2FA), redirect ke /login dengan flash success
        $verifyResponse = $this->get($reactivationUrl);
        $verifyResponse->assertRedirect(route('login'));
        $verifyResponse->assertSessionHas('success');
        $this->assertGuest();

        $pelanggan->refresh();
        $this->assertNull($pelanggan->deactivated_at);
        $this->assertNull($pelanggan->deactivation_reason);
        $this->assertNull($pelanggan->reactivation_nonce);
        $this->assertNotNull($pelanggan->last_activity_at);

        // 6. Klik tautan yang sama untuk kedua kalinya -> gagal (sekali pakai)
        $this->get($reactivationUrl)
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        // 7. Uji tautan kedaluwarsa (> 30 menit) ditolak
        $pelanggan->forceFill([
            'deactivated_at' => now()->subDay(),
            'deactivation_reason' => AccountLifecycleService::REASON_INACTIVITY,
        ])->save();

        $expiredUrl = app(AccountLifecycleService::class)->sendReactivationLink($pelanggan);

        $this->travel(31)->minutes();
        try {
            $this->get($expiredUrl)
                ->assertRedirect(route('login'))
                ->assertSessionHas('error');

            $this->assertTrue($pelanggan->fresh()->isDeactivatedForInactivity());
        } finally {
            $this->travelBack();
        }

        // Aktifkan kembali agar dapat menguji login ulang normal
        $pelanggan->forceFill([
            'deactivated_at' => null,
            'deactivation_reason' => null,
            'reactivation_nonce' => null,
        ])->save();

        // 8. Login ulang setelah akun aktif berhasil (melalui OTP Email 2FA)
        $this->completePelangganEmailOtpLogin($email, 'Rahasia123')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($pelanggan);
    }

    /**
     * Akun yang dinonaktifkan oleh Admin tidak bisa login maupun re-aktivasi mandiri lewat email, dan Admin tidak bisa menonaktifkan dirinya sendiri.
     */
    public function test_akun_nonaktif_oleh_admin_tidak_bisa_login_dan_tidak_bisa_reaktivasi_mandiri(): void
    {
        Mail::fake();

        $admin = User::factory()->create(['role' => 'admin']);
        $pelanggan = User::factory()->create([
            'role' => 'pelanggan',
            'email' => 'admin-ban-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => Hash::make('Rahasia123'),
        ]);

        // 1. Admin menonaktifkan pelanggan secara manual
        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $pelanggan->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $pelanggan->refresh();
        $this->assertNotNull($pelanggan->deactivated_at);
        $this->assertSame(AccountLifecycleService::REASON_ADMIN, $pelanggan->deactivation_reason);

        // Filter tab "Akun nonaktif" di panel admin menampilkan pelanggan ini
        $this->actingAs($admin)
            ->get(route('admin.users.index', ['status' => 'nonaktif']))
            ->assertOk()
            ->assertSee($pelanggan->email)
            ->assertSee('Nonaktif (Admin)');

        // 2. Admin tidak dapat menonaktifkan akunnya sendiri
        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $admin->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($admin->fresh()->deactivated_at);

        // 3. Pelanggan mencoba login -> gagal dengan error validasi, tetap guest, tanpa mengirim email aktivasi
        $this->post('/logout');

        $this->post(route('login.post'), [
            'email' => $pelanggan->email,
            'password' => 'Rahasia123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        Mail::assertNothingSent();

        // 4. Admin mengaktifkan kembali pelanggan -> pelanggan bisa login lagi
        $this->actingAs($admin)
            ->patch(route('admin.users.toggle-status', $pelanggan->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($pelanggan->fresh()->deactivated_at);
        $this->assertNull($pelanggan->fresh()->deactivation_reason);

        $this->post('/logout');

        $this->completePelangganEmailOtpLogin($pelanggan->email, 'Rahasia123')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($pelanggan);
    }

    /**
     * Middleware TrackUserActivity langsung melogout paksa sesi aktif apabila akun sudah berstatus nonaktif di database.
     */
    public function test_middleware_melogout_paksa_sesi_yang_masih_aktif_jika_akun_dinonaktifkan(): void
    {
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);
        $pelanggan->forceFill([
            'deactivated_at' => now(),
            'deactivation_reason' => AccountLifecycleService::REASON_INACTIVITY,
        ])->save();

        $response = $this->actingAs($pelanggan)->get(route('profile.edit'));

        $this->assertGuest();
        $response->assertRedirect(route('login'));
        $response->assertSessionHas('error');
    }

    /**
     * Admin dapat menjalankan pembersihan otomatis dari panel admin, sedangkan pelanggan dan kasir ditolak 403.
     */
    public function test_admin_dapat_menjalankan_pembersihan_otomatis_dari_panel_admin(): void
    {
        Mail::fake();
        Storage::fake('local');

        $admin = User::factory()->create(['role' => 'admin']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);

        $this->actingAs($pelanggan)->post(route('admin.maintenance.run'))->assertForbidden();
        $this->actingAs($kasir)->post(route('admin.maintenance.run'))->assertForbidden();
        $this->actingAs($pelanggan)->patch(route('admin.users.toggle-status', $admin->id))->assertForbidden();
        $this->actingAs($kasir)->patch(route('admin.users.toggle-status', $pelanggan->id))->assertForbidden();

        $response = $this->actingAs($admin)->post(route('admin.maintenance.run'));

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertStringContainsString('Pembersihan otomatis selesai:', (string) session('success'));
    }

    /**
     * Buat unit armada sementara untuk pengujian guard transaksi aktif.
     */
    private function createCar(): KatalogMobil
    {
        $category = KategoriMobil::create([
            'nama_kategori' => 'Uji Lifecycle '.Str::upper(Str::random(4)),
        ]);
        $suffix = Str::upper(Str::random(5));

        return KatalogMobil::create([
            'id_kategori' => $category->id_kategori,
            'plat_nomor' => 'L '.$suffix,
            'merk_model' => 'Mobil Lifecycle '.$suffix,
            'slug' => 'mobil-lifecycle-'.Str::lower($suffix),
            'harga_sewa' => 300000,
            'status_ketersediaan' => 'tersedia',
            'versi' => 1,
        ]);
    }

    /**
     * Selesaikan alur login wajib 2FA OTP Email untuk akun pelanggan.
     */
    private function completePelangganEmailOtpLogin(string $email, string $password): TestResponse
    {
        Mail::fake();
        $capturedOtp = null;

        $this->post(route('login.post'), [
            'email' => $email,
            'password' => $password,
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        Mail::assertSent(TwoFactorEmailOtpMail::class, function (TwoFactorEmailOtpMail $mail) use (&$capturedOtp): bool {
            $capturedOtp = $mail->otpCode;

            return true;
        });

        $this->assertNotNull($capturedOtp);

        return $this->post(route('two-factor.challenge.verify'), [
            'code' => $capturedOtp,
        ]);
    }
}
