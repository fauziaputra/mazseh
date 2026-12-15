<?php

namespace Tests\Feature;

use App\Mail\TwoFactorEmailOtpMail;
use App\Models\LogActivity;
use App\Models\TwoFactorEmailCode;
use App\Models\TwoFactorTrustedDevice;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pelanggan wajib OTP Email 6 digit saat login, tersimpan ter-hash, banner dev tidak bocor di testing, dan mengisi email_verified_at.
     */
    public function test_pelanggan_wajib_otp_email_saat_login_dan_mengisi_email_verified_at(): void
    {
        Mail::fake();

        // Pastikan kolom 2FA tidak mass-assignable dan tersembunyi dari serialisasi
        $massAssigned = User::create([
            'name' => 'Mass Guard 2FA',
            'email' => 'mass-2fa-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => 'Rahasia123',
            'two_factor_secret' => 'FORBIDDEN_SECRET',
            'two_factor_recovery_codes' => '["FAKE-CODE"]',
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_slice' => 999999,
        ]);

        $freshGuard = $massAssigned->fresh();
        $this->assertNull($freshGuard->two_factor_secret);
        $this->assertNull($freshGuard->two_factor_recovery_codes);
        $this->assertNull($freshGuard->two_factor_confirmed_at);
        $this->assertNull($freshGuard->two_factor_last_used_slice);

        $email = 'pelanggan-otp-'.Str::lower(Str::random(6)).'@mazseh.test';
        $pelanggan = User::factory()->unverified()->create([
            'role' => 'pelanggan',
            'email' => $email,
            'password' => Hash::make('Rahasia123'),
        ]);

        $this->assertNull($pelanggan->email_verified_at);

        // 1. Login kredensial valid -> belum membuat sesi, redirect ke /2fa/verifikasi, kirim OTP Email
        $this->post(route('login.post'), [
            'email' => $email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        // Tidak dapat mem-bypass 2FA dengan langsung membuka halaman pelanggan
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        session()->forget('url.intended');

        $capturedOtp = $this->captureSentEmailOtp($pelanggan);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $capturedOtp);

        // Kode OTP di database wajib ter-hash, bukan plaintext
        $otpRecord = TwoFactorEmailCode::where('user_id', $pelanggan->id)->latest('id')->firstOrFail();
        $this->assertNotSame($capturedOtp, $otpRecord->code_hash);
        $this->assertTrue(Hash::check($capturedOtp, $otpRecord->code_hash));
        $this->assertArrayNotHasKey('code_hash', $otpRecord->toArray());

        // 2. Halaman /2fa/verifikasi tampil 200 OK dan TIDAK membocorkan kode OTP (APP_ENV=testing & MAIL_MAILER=array)
        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertSee(app(TwoFactorService::class)->maskEmail($email))
            ->assertDontSee($capturedOtp)
            ->assertDontSee('Mode Dev Lokal');

        // 3. Submit OTP valid -> berhasil login, redirect ke home, email_verified_at terisi, record OTP consumed
        $this->post(route('two-factor.challenge.verify'), [
            'code' => $capturedOtp,
        ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($pelanggan);
        $this->assertNotNull($pelanggan->fresh()->email_verified_at);
        $this->assertNotNull($otpRecord->fresh()->consumed_at);
    }

    /**
     * OTP Email menolak kode salah, hangus setelah 5x salah coba, kedaluwarsa setelah 5 menit, dan cooldown resend 60 detik.
     */
    public function test_otp_email_menolak_kode_salah_hangus_setelah_5_kali_dan_kadaluwarsa_5_menit(): void
    {
        Mail::fake();

        $email = 'pelanggan-otp-err-'.Str::lower(Str::random(6)).'@mazseh.test';
        $pelanggan = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $email,
            'password' => Hash::make('Rahasia123'),
        ]);

        RateLimiter::clear('2fa-otp-resend|'.$pelanggan->id);

        $this->post(route('login.post'), [
            'email' => $email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $firstOtp = $this->captureSentEmailOtp($pelanggan);
        $wrongCode = $firstOtp === '000000' ? '111111' : '000000';

        // 1. Salah 4 kali -> ditolak dengan sisa percobaan dan tercatat LOGIN_FAILED
        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post(route('two-factor.challenge.verify'), [
                'code' => $wrongCode,
            ])->assertSessionHasErrors('code');

            $this->assertGuest();
        }

        $record = TwoFactorEmailCode::where('user_id', $pelanggan->id)->latest('id')->firstOrFail();
        $this->assertSame(4, $record->attempts);
        $this->assertNull($record->consumed_at);
        $this->assertTrue(
            LogActivity::where('user_id', $pelanggan->id)
                ->where('jenis_aksi', 'LOGIN_FAILED')
                ->where('keterangan', 'like', '%OTP Email 2FA%')
                ->exists()
        );

        // 2. Salah ke-5 -> OTP langsung hangus; memasukkan kode yang benar setelahnya tetap ditolak
        $this->post(route('two-factor.challenge.verify'), [
            'code' => $wrongCode,
        ])->assertSessionHasErrors('code');

        $this->assertNotNull($record->fresh()->consumed_at);

        $this->post(route('two-factor.challenge.verify'), [
            'code' => $firstOtp,
        ])->assertSessionHasErrors('code');
        $this->assertGuest();

        // 3. Kirim ulang segera terkena cooldown 60 detik
        $this->from(route('two-factor.challenge'))
            ->post(route('two-factor.resend'))
            ->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHas('error');

        // 4. Setelah 61 detik -> kirim ulang berhasil, lalu uji kedaluwarsa setelah 6 menit
        $this->travel(61)->seconds();
        try {
            Mail::fake();

            $this->from(route('two-factor.challenge'))
                ->post(route('two-factor.resend'))
                ->assertRedirect(route('two-factor.challenge'))
                ->assertSessionHas('status');

            $secondOtp = $this->captureSentEmailOtp($pelanggan);

            // Majukan 6 menit (> 5 menit TTL OTP, masih dalam 10 menit challenge session)
            $this->travel(6)->minutes();

            $this->post(route('two-factor.challenge.verify'), [
                'code' => $secondOtp,
            ])->assertSessionHasErrors('code');

            $this->assertGuest();
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Staf yang belum setup TOTP dipaksa onboarding ke /2fa/setup dengan QR SVG lokal dan mendapat 8 recovery codes sekali lihat.
     */
    public function test_staf_belum_setup_totp_dipaksa_onboarding_qr_lokal_dan_mendapat_8_recovery_codes(): void
    {
        $kasir = User::factory()->create([
            'role' => 'kasir',
            'email' => 'kasir-onboard-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => Hash::make('Rahasia123'),
        ]);

        $this->assertFalse($kasir->hasConfirmedTotp());

        // 1. Login -> guest, diarahkan ke /2fa/setup
        $this->post(route('login.post'), [
            'email' => $kasir->email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.setup'));

        $this->assertGuest();

        // 2. Tidak bisa bypass langsung ke /kasir sebelum selesai setup
        $this->get(route('kasir.dashboard'))->assertRedirect(route('login'));

        // 3. Halaman /2fa/setup merender QR SVG lokal dan setup secret Base32
        $setupResponse = $this->get(route('two-factor.setup'))->assertOk();
        $setupResponse->assertSee('<svg', false);

        $secret = (string) session('two_factor.setup_secret');
        $this->assertNotEmpty($secret);
        $setupResponse->assertSee($secret);

        // 4. Kode TOTP salah ditolak dan mencatat LOGIN_FAILED
        $this->post(route('two-factor.setup.confirm'), [
            'code' => '000000',
        ])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertTrue(
            LogActivity::where('user_id', $kasir->id)
                ->where('jenis_aksi', 'LOGIN_FAILED')
                ->where('keterangan', 'like', '%setup 2FA TOTP%')
                ->exists()
        );

        // 5. Kode TOTP valid mengaktifkan TOTP, meloginkan staf, dan redirect ke halaman 8 recovery codes
        $validCode = (new Google2FA)->getCurrentOtp($secret);

        $this->post(route('two-factor.setup.confirm'), [
            'code' => $validCode,
        ])->assertRedirect(route('two-factor.recovery-codes'));

        $this->assertAuthenticatedAs($kasir);

        $kasir->refresh();
        $this->assertNotNull($kasir->two_factor_confirmed_at);
        $this->assertSame(8, $kasir->remainingRecoveryCodesCount());
        $this->assertArrayNotHasKey('two_factor_secret', $kasir->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $kasir->toArray());

        // Nilai mentah two_factor_secret di DB wajib terenkripsi (berbeda dari plaintext $secret)
        $rawDbSecret = DB::table('users')->where('id', $kasir->id)->value('two_factor_secret');
        $this->assertIsString($rawDbSecret);
        $this->assertNotSame($secret, $rawDbSecret);
        $this->assertSame($secret, $kasir->two_factor_secret);

        // 6. Halaman /2fa/recovery-codes menampilkan 8 kode 1x saja; refresh kedua langsung ke dashboard
        $recoveryPage = $this->get(route('two-factor.recovery-codes'))->assertOk();
        $recoveryCodes = $recoveryPage->viewData('recoveryCodes');
        $this->assertCount(8, $recoveryCodes);

        foreach ($recoveryCodes as $code) {
            $recoveryPage->assertSee($code);
        }

        $this->get(route('two-factor.recovery-codes'))
            ->assertRedirect(route('kasir.dashboard'));
    }

    /**
     * Login TOTP staf mencegah replay attack dalam jendela 30 detik yang sama dan mendukung recovery code sekali pakai.
     */
    public function test_login_totp_staf_mencegah_replay_attack_dan_mendukung_recovery_code_sekali_pakai(): void
    {
        $twoFactor = app(TwoFactorService::class);
        $google2fa = new Google2FA;

        $kasir = User::factory()->create([
            'role' => 'kasir',
            'email' => 'kasir-replay-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => Hash::make('Rahasia123'),
        ]);

        $secret = $twoFactor->generateTotpSecret();
        $generatedCodes = $twoFactor->generateRecoveryCodesPair();

        $kasir->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($generatedCodes['hashed'], JSON_THROW_ON_ERROR),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_slice' => null,
        ])->save();

        // 1. Login pertama dengan TOTP valid -> berhasil & two_factor_last_used_slice terisi
        $this->post(route('login.post'), [
            'email' => $kasir->email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $currentCode = $google2fa->oathTotp($secret, (int) floor(now()->timestamp / 30));

        $this->post(route('two-factor.challenge.verify'), [
            'code' => $currentCode,
        ])->assertRedirect(route('kasir.dashboard'));

        $this->assertAuthenticatedAs($kasir);
        $this->assertNotNull($kasir->fresh()->two_factor_last_used_slice);

        // 2. Logout & segera coba login ulang dari perangkat baru dengan kode TOTP 6 digit yang PERSIS SAMA -> DITOLAK (replay protection)
        $this->post(route('logout'));
        $this->assertGuest();
        $kasir->twoFactorTrustedDevices()->delete();

        $this->post(route('login.post'), [
            'email' => $kasir->email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.challenge.verify'), [
            'code' => $currentCode,
        ])->assertSessionHasErrors('code');
        $this->assertGuest();

        // 3. Login menggunakan 1 Recovery Code (case-insensitive) -> berhasil & sisa berkurang dari 8 menjadi 7
        $firstRecoveryCode = $generatedCodes['plain'][0];

        $this->post(route('two-factor.challenge.verify'), [
            'use_recovery' => '1',
            'recovery_code' => strtolower($firstRecoveryCode),
        ])->assertRedirect(route('kasir.dashboard'));

        $this->assertAuthenticatedAs($kasir);
        $this->assertSame(7, $kasir->fresh()->remainingRecoveryCodesCount());

        // 4. Coba pakai Recovery Code yang sama kedua kali -> DITOLAK (sekali pakai)
        $this->post(route('logout'));

        $this->post(route('login.post'), [
            'email' => $kasir->email,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.challenge.verify'), [
            'use_recovery' => '1',
            'recovery_code' => $firstRecoveryCode,
        ])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    /**
     * Staf dapat membuat ulang 8 kode pemulihan dan melakukan rotasi perangkat Authenticator di halaman /pengaturan.
     */
    public function test_staf_dapat_regenerate_recovery_codes_dan_rotasi_perangkat_authenticator_di_pengaturan(): void
    {
        $twoFactor = app(TwoFactorService::class);
        $google2fa = new Google2FA;

        $kasir = User::factory()->create([
            'role' => 'kasir',
            'email' => 'kasir-settings-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => Hash::make('Rahasia123'),
        ]);

        $oldSecret = $twoFactor->generateTotpSecret();
        $oldRecoveryPair = $twoFactor->generateRecoveryCodesPair();
        $kasir->forceFill([
            'two_factor_secret' => $oldSecret,
            'two_factor_recovery_codes' => json_encode($oldRecoveryPair['hashed'], JSON_THROW_ON_ERROR),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_slice' => null,
        ])->save();

        // 1. Regenerate recovery codes menolak kata sandi salah
        $this->actingAs($kasir)
            ->post(route('staff.settings.two-factor.recovery-codes'), [
                'current_password_recovery' => 'SalahTotal123',
            ])
            ->assertSessionHasErrors('current_password_recovery', null, 'twoFactorRecovery');

        // 2. Regenerate recovery codes dengan kata sandi benar menghasilkan 8 kode baru & menghanguskan kode lama
        $this->actingAs($kasir)
            ->post(route('staff.settings.two-factor.recovery-codes'), [
                'current_password_recovery' => 'Rahasia123',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $newRecoveryCodes = session('staff_fresh_recovery_codes');
        $this->assertIsArray($newRecoveryCodes);
        $this->assertCount(8, $newRecoveryCodes);
        $this->assertFalse($twoFactor->consumeRecoveryCode($kasir->fresh(), $oldRecoveryPair['plain'][0]));

        // Halaman /pengaturan menampilkan 8 kode baru 1x
        $this->actingAs($kasir->fresh())
            ->get(route('staff.settings.edit'))
            ->assertOk()
            ->assertSee($newRecoveryCodes[0]);

        // 3. Mulai rotasi perangkat Authenticator (wajib kata sandi + TOTP aktif valid)
        $this->travel(31)->seconds();
        try {
            $activeTotpCode = $google2fa->oathTotp($oldSecret, (int) floor(now()->timestamp / 30));

            $this->actingAs($kasir->fresh())
                ->post(route('staff.settings.two-factor.rotate.start'), [
                    'current_password_rotate' => 'Rahasia123',
                    'current_totp_code' => $activeTotpCode,
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $pendingNewSecret = (string) session('staff_totp_rotation_secret');
            $this->assertNotEmpty($pendingNewSecret);
            $this->assertNotSame($oldSecret, $pendingNewSecret);

            // Halaman /pengaturan menampilkan QR SVG baru
            $this->actingAs($kasir->fresh())
                ->get(route('staff.settings.edit'))
                ->assertOk()
                ->assertSee('<svg', false)
                ->assertSee($pendingNewSecret);

            // Konfirmasi dengan kode TOTP dari perangkat baru
            $newDeviceCode = $google2fa->oathTotp($pendingNewSecret, (int) floor(now()->timestamp / 30));

            $this->actingAs($kasir->fresh())
                ->post(route('staff.settings.two-factor.rotate.confirm'), [
                    'new_totp_code' => $newDeviceCode,
                ])
                ->assertRedirect()
                ->assertSessionHas('success');

            $kasir->refresh();
            $this->assertSame($pendingNewSecret, $kasir->two_factor_secret);
            $this->assertSame(8, $kasir->remainingRecoveryCodesCount());
            $this->assertNull(session('staff_totp_rotation_secret'));
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Admin dapat mereset 2FA staf lain (bukan diri sendiri), non-admin ditolak 403, dan CLI darurat mazseh:reset-2fa mereset 2FA Admin.
     */
    public function test_admin_dan_cli_darurat_dapat_mereset_2fa_staf_dengan_proteksi_diri_sendiri(): void
    {
        $twoFactor = app(TwoFactorService::class);

        $admin = User::factory()->create(['role' => 'admin']);
        $kasir = User::factory()->create(['role' => 'kasir']);
        $pelanggan = User::factory()->create(['role' => 'pelanggan']);

        foreach ([$admin, $kasir] as $staff) {
            $staff->forceFill([
                'two_factor_secret' => $twoFactor->generateTotpSecret(),
                'two_factor_recovery_codes' => json_encode($twoFactor->generateRecoveryCodesPair()['hashed'], JSON_THROW_ON_ERROR),
                'two_factor_confirmed_at' => now(),
                'two_factor_last_used_slice' => 123456,
            ])->save();
        }

        $kasirSessionId = 'sess-2fa-'.Str::random(24);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => $kasirSessionId,
                'user_id' => $kasir->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('test'),
                'last_activity' => now()->timestamp,
            ]);
        }

        // 1. Pelanggan & Kasir ditolak 403 mengakses endpoint reset 2FA Admin
        $this->actingAs($pelanggan)->post(route('admin.users.reset-2fa', $kasir->id))->assertForbidden();
        $this->actingAs($kasir)->post(route('admin.users.reset-2fa', $admin->id))->assertForbidden();

        // 2. Admin tidak boleh mereset 2FA akunnya sendiri melalui panel admin
        $this->actingAs($admin)
            ->post(route('admin.users.reset-2fa', $admin->id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasConfirmedTotp());

        // 3. Admin mereset 2FA Kasir -> seluruh kolom TOTP menjadi null, sesi dihapus, audit log tercatat
        $this->actingAs($admin)
            ->post(route('admin.users.reset-2fa', $kasir->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $kasir->refresh();
        $this->assertNull($kasir->two_factor_secret);
        $this->assertNull($kasir->two_factor_recovery_codes);
        $this->assertNull($kasir->two_factor_confirmed_at);
        $this->assertNull($kasir->two_factor_last_used_slice);

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['id' => $kasirSessionId]);
        }

        $this->assertTrue(
            LogActivity::where('user_id', $admin->id)
                ->where('tabel_terdampak', 'users')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', 'like', "%mereset 2FA TOTP milik {$kasir->email}%")
                ->exists()
        );

        // 4. Perintah CLI darurat mazseh:reset-2fa berhasil mereset 2FA milik Admin
        $this->artisan('mazseh:reset-2fa', ['email' => $admin->email])->assertSuccessful();

        $admin->refresh();
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_recovery_codes);
        $this->assertNull($admin->two_factor_confirmed_at);
        $this->assertNull($admin->two_factor_last_used_slice);
    }

    /**
     * Perangkat tepercaya pelanggan berlaku 24 jam di browser sama, tetap wajib OTP di browser baru, dan wajib OTP lagi setelah > 24 jam.
     */
    public function test_trusted_device_pelanggan_berlaku_24_jam_di_browser_sama_dan_wajib_otp_di_browser_baru(): void
    {
        Mail::fake();

        $email = 'trusted-cust-'.Str::lower(Str::random(6)).'@mazseh.test';
        $pelanggan = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $email,
            'password' => Hash::make('Rahasia123'),
        ]);

        // 1. Login pertama di Browser A -> wajib OTP Email & menerbitkan Trusted Device cookie 24 jam
        $this->withHeader('User-Agent', 'Browser-A/1.0')
            ->post(route('login.post'), [
                'email' => $email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('two-factor.challenge'));

        $otp = $this->captureSentEmailOtp($pelanggan);

        $verifyResponse = $this->withHeader('User-Agent', 'Browser-A/1.0')
            ->post(route('two-factor.challenge.verify'), ['code' => $otp]);

        $verifyResponse->assertRedirect(route('home'));
        $verifyResponse->assertCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE);
        $this->assertAuthenticatedAs($pelanggan);

        $trustedCookieValue = $verifyResponse->getCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE)?->getValue();
        $this->assertNotNull($trustedCookieValue);
        $this->assertSame(1, TwoFactorTrustedDevice::where('user_id', $pelanggan->id)->count());

        // 2. Logout lalu login lagi di Browser A dalam 24 jam -> langsung masuk tanpa OTP baru
        $this->post(route('logout'));
        $this->assertGuest();

        Mail::fake();
        $this->withHeader('User-Agent', 'Browser-A/1.0')
            ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, (string) $trustedCookieValue)
            ->post(route('login.post'), [
                'email' => $email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($pelanggan);
        Mail::assertNothingSent();

        // 3. Login dari Browser B (User-Agent berbeda) meski membawa cookie -> tetap wajib OTP
        $this->post(route('logout'));
        $this->assertGuest();

        Mail::fake();
        $this->withHeader('User-Agent', 'Browser-B-Attacker/2.0')
            ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, (string) $trustedCookieValue)
            ->post(route('login.post'), [
                'email' => $email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
        Mail::assertSent(TwoFactorEmailOtpMail::class, function (TwoFactorEmailOtpMail $mail) use ($pelanggan): bool {
            return $mail->hasTo($pelanggan->email);
        });

        // 4. Setelah melewati 24 jam, Browser A wajib OTP lagi
        $this->travel(24 * 60 + 1)->minutes();
        try {
            Mail::fake();
            $this->withHeader('User-Agent', 'Browser-A/1.0')
                ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, (string) $trustedCookieValue)
                ->post(route('login.post'), [
                    'email' => $email,
                    'password' => 'Rahasia123',
                ])->assertRedirect(route('two-factor.challenge'));

            $this->assertGuest();
            Mail::assertSent(TwoFactorEmailOtpMail::class, function (TwoFactorEmailOtpMail $mail) use ($pelanggan): bool {
                return $mail->hasTo($pelanggan->email);
            });
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Perangkat tepercaya staf (Admin/Kasir) berlaku 12 jam di browser sama, kedaluwarsa > 12 jam, tidak diterbitkan oleh Recovery Code, dan hangus saat ganti sandi / reset 2FA.
     */
    public function test_trusted_device_staf_berlaku_12_jam_dan_hangus_saat_perubahan_keamanan(): void
    {
        $twoFactor = app(TwoFactorService::class);
        $google2fa = new Google2FA;

        $kasir = User::factory()->create([
            'role' => 'kasir',
            'email' => 'trusted-kasir-'.Str::lower(Str::random(6)).'@mazseh.test',
            'password' => Hash::make('Rahasia123'),
        ]);

        $secret = $twoFactor->generateTotpSecret();
        $recoveryPair = $twoFactor->generateRecoveryCodesPair();
        $kasir->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => json_encode($recoveryPair['hashed'], JSON_THROW_ON_ERROR),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_slice' => null,
        ])->save();

        // 1. Login via Recovery Code darurat TIDAK menerbitkan cookie Trusted Device
        $this->withHeader('User-Agent', 'Emergency-Browser/1.0')
            ->post(route('login.post'), [
                'email' => $kasir->email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('two-factor.challenge'));

        $recoveryResponse = $this->withHeader('User-Agent', 'Emergency-Browser/1.0')
            ->post(route('two-factor.challenge.verify'), [
                'use_recovery' => '1',
                'recovery_code' => $recoveryPair['plain'][0],
            ]);
        $recoveryResponse->assertRedirect(route('kasir.dashboard'));
        $recoveryResponse->assertCookieMissing(TwoFactorService::TRUSTED_DEVICE_COOKIE);
        $this->assertSame(0, TwoFactorTrustedDevice::where('user_id', $kasir->id)->count());

        $this->post(route('logout'));

        // 2. Login via TOTP valid menerbitkan Trusted Device 12 jam
        $this->withHeader('User-Agent', 'Staff-Browser/1.0')
            ->post(route('login.post'), [
                'email' => $kasir->email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('two-factor.challenge'));

        $totpCode = $google2fa->oathTotp($secret, (int) floor(now()->timestamp / 30));
        $totpResponse = $this->withHeader('User-Agent', 'Staff-Browser/1.0')
            ->post(route('two-factor.challenge.verify'), ['code' => $totpCode]);

        $totpResponse->assertRedirect(route('kasir.dashboard'));
        $totpResponse->assertCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE);
        $staffCookie = $totpResponse->getCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE)?->getValue();
        $this->assertNotNull($staffCookie);

        // 3. Login ulang dalam 12 jam dari browser sama -> langsung ke dashboard kasir tanpa TOTP
        $this->post(route('logout'));
        $this->withHeader('User-Agent', 'Staff-Browser/1.0')
            ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, (string) $staffCookie)
            ->post(route('login.post'), [
                'email' => $kasir->email,
                'password' => 'Rahasia123',
            ])->assertRedirect(route('kasir.dashboard'));
        $this->assertAuthenticatedAs($kasir);

        // 4. Ganti kata sandi di /pengaturan mencabut seluruh Trusted Device
        $this->actingAs($kasir)
            ->put(route('staff.settings.password'), [
                'current_password' => 'Rahasia123',
                'password' => 'SandiBaru99',
                'password_confirmation' => 'SandiBaru99',
            ])->assertSessionHasNoErrors();

        $this->assertSame(0, TwoFactorTrustedDevice::where('user_id', $kasir->id)->count());

        // Login ulang memakai cookie lama -> wajib TOTP lagi
        $this->post(route('logout'));
        $this->withHeader('User-Agent', 'Staff-Browser/1.0')
            ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, (string) $staffCookie)
            ->post(route('login.post'), [
                'email' => $kasir->email,
                'password' => 'SandiBaru99',
            ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        // 5. Terbitkan lagi lalu uji kedaluwarsa setelah > 12 jam
        $this->travel(31)->seconds();
        try {
            $freshCode = $google2fa->oathTotp($secret, (int) floor(now()->timestamp / 30));
            $freshResp = $this->withHeader('User-Agent', 'Staff-Browser/1.0')
                ->post(route('two-factor.challenge.verify'), ['code' => $freshCode]);
            $freshResp->assertRedirect(route('kasir.dashboard'));
            $freshCookie = (string) $freshResp->getCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE)?->getValue();

            $this->post(route('logout'));
            $this->travel(12 * 60 + 1)->minutes();

            $this->withHeader('User-Agent', 'Staff-Browser/1.0')
                ->withCookie(TwoFactorService::TRUSTED_DEVICE_COOKIE, $freshCookie)
                ->post(route('login.post'), [
                    'email' => $kasir->email,
                    'password' => 'SandiBaru99',
                ])->assertRedirect(route('two-factor.challenge'));
            $this->assertGuest();
        } finally {
            $this->travelBack();
        }
    }

    /**
     * Mode evaluasi demo "preview" menampilkan kode 1-klik khusus akun demo (tanpa saling mengunci juri) dan tidak pernah bocor ke akun real.
     */
    public function test_mode_evaluasi_demo_preview_menampilkan_kode_khusus_akun_demo_tanpa_membocorkan_akun_real(): void
    {
        $demoCustomerEmail = 'demo-cust-'.Str::lower(Str::random(5)).'@mazseh.demo';
        $demoAdminEmail = 'demo-admin-'.Str::lower(Str::random(5)).'@mazseh.demo';
        $realCustomerEmail = 'real-cust-'.Str::lower(Str::random(5)).'@gmail.com';

        $demoCustomer = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $demoCustomerEmail,
            'password' => Hash::make('Rahasia123'),
        ]);
        $demoAdmin = User::factory()->create([
            'role' => 'admin',
            'email' => $demoAdminEmail,
            'password' => Hash::make('Rahasia123'),
        ]);
        $realCustomer = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $realCustomerEmail,
            'password' => Hash::make('Rahasia123'),
        ]);

        config([
            'auth.two_factor.demo_mode' => TwoFactorService::DEMO_MODE_PREVIEW,
            'auth.two_factor.demo_emails' => [$demoCustomerEmail, $demoAdminEmail],
        ]);

        // 1. Pelanggan .demo -> masuk /2fa/verifikasi, tanpa spam SMTP bounce, tampil kode preview, dan bisa login
        Mail::fake();
        $this->post(route('login.post'), [
            'email' => $demoCustomerEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        Mail::assertNothingSent();

        $custChallenge = $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertSee('Mode Evaluasi Akun Demo')
            ->assertSee('Isi Kode Otomatis');

        $demoOtp = (string) $custChallenge->viewData('demoCodePreview');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $demoOtp);
        $custChallenge->assertSee($demoOtp);

        $this->post(route('two-factor.challenge.verify'), ['code' => $demoOtp])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($demoCustomer);

        $this->post(route('logout'));

        // 2. Admin .demo tanpa TOTP sebelumnya -> otomatis disiapkan, langsung ke /2fa/verifikasi (bukan /2fa/setup), tidak saling mengunci 2 juri
        $this->assertFalse($demoAdmin->hasConfirmedTotp());

        $this->post(route('login.post'), [
            'email' => $demoAdminEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        $adminChallenge = $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertSee('Mode Evaluasi Akun Demo')
            ->assertSee('Isi Kode Otomatis');

        $demoTotp = (string) $adminChallenge->viewData('demoCodePreview');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $demoTotp);

        // Juri 1 masuk dengan kode TOTP demo
        $this->post(route('two-factor.challenge.verify'), ['code' => $demoTotp])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($demoAdmin);

        // Juri 2 masuk dari perangkat berbeda di jendela 30 detik yang sama dengan kode yang sama -> tetap bisa masuk
        $this->post(route('logout'));
        $demoAdmin->twoFactorTrustedDevices()->delete();

        $this->post(route('login.post'), [
            'email' => $demoAdminEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->post(route('two-factor.challenge.verify'), ['code' => $demoTotp])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($demoAdmin);

        $this->post(route('logout'));

        // 3. Akun pelanggan real -> TIDAK boleh menampilkan banner demo dan tetap kirim email OTP sungguhan
        Mail::fake();
        $this->post(route('login.post'), [
            'email' => $realCustomerEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));

        $realOtp = $this->captureSentEmailOtp($realCustomer);
        $this->get(route('two-factor.challenge'))
            ->assertOk()
            ->assertDontSee('Mode Evaluasi Akun Demo')
            ->assertDontSee($realOtp);
    }

    /**
     * Mode evaluasi demo "bypass" hanya melewati 2FA untuk email demo terdaftar, sedangkan akun real tetap wajib 2FA.
     */
    public function test_mode_evaluasi_demo_bypass_hanya_melewati_2fa_untuk_akun_demo(): void
    {
        Mail::fake();

        $demoEmail = 'bypass-demo-'.Str::lower(Str::random(5)).'@mazseh.demo';
        $realEmail = 'bypass-real-'.Str::lower(Str::random(5)).'@gmail.com';

        $demoUser = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $demoEmail,
            'password' => Hash::make('Rahasia123'),
        ]);
        $realUser = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $realEmail,
            'password' => Hash::make('Rahasia123'),
        ]);

        config([
            'auth.two_factor.demo_mode' => TwoFactorService::DEMO_MODE_BYPASS,
            'auth.two_factor.demo_emails' => [$demoEmail],
        ]);

        // Akun demo langsung masuk tanpa OTP
        $this->post(route('login.post'), [
            'email' => $demoEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($demoUser);
        Mail::assertNothingSent();

        $this->post(route('logout'));

        // Akun real tetap wajib melewati OTP Email 2FA
        $this->post(route('login.post'), [
            'email' => $realEmail,
            'password' => 'Rahasia123',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        Mail::assertSent(TwoFactorEmailOtpMail::class, function (TwoFactorEmailOtpMail $mail) use ($realUser): bool {
            return $mail->hasTo($realUser->email);
        });
    }

    /**
     * Ambil kode OTP Email 6 digit yang dikirimkan ke pengguna tertentu pada Mail::fake().
     */
    private function captureSentEmailOtp(User $user): string
    {
        /** @var TwoFactorEmailOtpMail|null $mail */
        $mail = Mail::sent(
            TwoFactorEmailOtpMail::class,
            fn (TwoFactorEmailOtpMail $mailable): bool => $mailable->hasTo($user->email)
        )->last();

        $this->assertInstanceOf(TwoFactorEmailOtpMail::class, $mail);

        return $mail->otpCode;
    }
}
