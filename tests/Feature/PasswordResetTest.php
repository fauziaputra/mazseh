<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Mail\TwoFactorEmailOtpMail;
use App\Models\LogActivity;
use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Pengguna dapat meminta tautan reset, memperbarui kata sandi sekali pakai, mengeluarkan sesi lama, dan tetap melewati 2FA saat login ulang.
     */
    public function test_lupa_kata_sandi_mengirim_tautan_reset_mengubah_password_menghapus_sesi_dan_tetap_wajib_2fa(): void
    {
        Mail::fake();

        $email = 'reset-user-'.Str::lower(Str::random(6)).'@mazseh.test';
        $user = User::factory()->create([
            'role' => 'pelanggan',
            'email' => $email,
            'password' => Hash::make('LamaRahasia1'),
        ]);

        $sessionId = 'sess-reset-'.Str::random(24);
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->insert([
                'id' => $sessionId,
                'user_id' => $user->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('test'),
                'last_activity' => now()->timestamp,
            ]);
        }

        // 1. Minta tautan pemulihan kata sandi
        $this->from(route('forgot-password'))
            ->post(route('forgot-password.post'), ['email' => '  '.strtoupper($email).'  '])
            ->assertRedirect(route('forgot-password'))
            ->assertSessionHas('status');

        $resetUrl = null;
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($user, &$resetUrl): bool {
            if ($mail->hasTo($user->email)) {
                $resetUrl = $mail->resetUrl;

                return true;
            }

            return false;
        });

        $this->assertNotNull($resetUrl);

        // Ekstrak token dari path /reset-password/{token}
        $path = (string) parse_url($resetUrl, PHP_URL_PATH);
        $token = basename($path);
        $this->assertNotEmpty($token);

        // Token tersimpan dalam bentuk hash di password_reset_tokens (bukan plaintext)
        $storedTokenHash = DB::table('password_reset_tokens')->where('email', $email)->value('token');
        $this->assertIsString($storedTokenHash);
        $this->assertNotSame($token, $storedTokenHash);

        // 2. Buka form reset password dari tautan email
        $this->get($resetUrl)
            ->assertOk()
            ->assertSee('Atur ulang kata sandi')
            ->assertSee($email);

        // 3. Kata sandi lemah ditolak
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $email,
            'password' => '123456',
            'password_confirmation' => '123456',
        ])->assertSessionHasErrors('password');

        // 4. Submit kata sandi baru yang kuat -> sukses, tetap guest (tidak bypass 2FA), hapus sesi lama, catat audit log
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $email,
            'password' => 'BaruRahasia99',
            'password_confirmation' => 'BaruRahasia99',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->assertGuest();
        $this->assertTrue(Hash::check('BaruRahasia99', $user->fresh()->password));
        $this->assertFalse(Hash::check('LamaRahasia1', $user->fresh()->password));

        if (Schema::hasTable('sessions')) {
            $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        }

        $this->assertTrue(
            LogActivity::where('user_id', $user->id)
                ->where('tabel_terdampak', 'users')
                ->where('jenis_aksi', 'UPDATE')
                ->where('keterangan', 'like', "%Mengatur ulang kata sandi%{$email}%")
                ->exists()
        );

        // 5. Token yang sama tidak bisa dipakai ulang (sekali pakai)
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $email,
            'password' => 'LainLagi88',
            'password_confirmation' => 'LainLagi88',
        ])->assertSessionHasErrors('email');

        // 6. Login ulang dengan kata sandi baru tetap melewati 2FA wajib
        Mail::fake();
        $this->post(route('login.post'), [
            'email' => $email,
            'password' => 'BaruRahasia99',
        ])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        Mail::assertSent(TwoFactorEmailOtpMail::class, function (TwoFactorEmailOtpMail $mail) use ($user): bool {
            return $mail->hasTo($user->email);
        });
    }

    /**
     * Endpoint lupa kata sandi tidak membocorkan keberadaan email dan tidak mengirim tautan ke akun yang dinonaktifkan oleh Admin.
     */
    public function test_lupa_kata_sandi_tidak_membocorkan_status_email_dan_menolak_akun_nonaktif_admin(): void
    {
        Mail::fake();

        // 1. Email tidak terdaftar -> tetap respons netral tanpa mengirim email
        $this->from(route('forgot-password'))
            ->post(route('forgot-password.post'), ['email' => 'tidak-ada-'.Str::lower(Str::random(6)).'@mazseh.test'])
            ->assertRedirect(route('forgot-password'))
            ->assertSessionHas('status');

        Mail::assertNothingSent();

        // 2. Akun dinonaktifkan oleh Admin -> respons netral tanpa mengirim email
        $banned = User::factory()->create([
            'role' => 'pelanggan',
            'email' => 'banned-reset-'.Str::lower(Str::random(6)).'@mazseh.test',
        ]);
        $banned->forceFill([
            'deactivated_at' => now(),
            'deactivation_reason' => AccountLifecycleService::REASON_ADMIN,
        ])->save();

        $this->from(route('forgot-password'))
            ->post(route('forgot-password.post'), ['email' => $banned->email])
            ->assertRedirect(route('forgot-password'))
            ->assertSessionHas('status');

        Mail::assertNothingSent();

        // Dan percobaan submit reset password langsung untuk akun nonaktif Admin ditolak
        $this->post(route('password.update'), [
            'token' => 'fake-token',
            'email' => $banned->email,
            'password' => 'BaruRahasia99',
            'password_confirmation' => 'BaruRahasia99',
        ])->assertSessionHasErrors('email');
    }
}
