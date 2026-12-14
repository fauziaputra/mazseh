<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TwoFactorEmailOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Buat instance email kode OTP 6 digit untuk verifikasi login pelanggan.
     */
    public function __construct(
        public User $user,
        public string $otpCode,
        public int $expiresInMinutes = 5,
    ) {}

    /**
     * Dapatkan amplop (subjek) email.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kode Verifikasi Login (OTP) Akun MAZSEH Anda',
        );
    }

    /**
     * Dapatkan definisi konten view email.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.two-factor-otp',
        );
    }

    /**
     * Dapatkan lampiran email.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
