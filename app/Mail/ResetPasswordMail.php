<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Buat instance email tautan pemulihan kata sandi akun MAZSEH.
     */
    public function __construct(
        public User $user,
        public string $resetUrl,
        public int $expiresInMinutes = 60,
    ) {}

    /**
     * Dapatkan amplop (subjek) email.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tautan Atur Ulang Kata Sandi Akun MAZSEH Anda',
        );
    }

    /**
     * Dapatkan definisi konten view email.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.reset-password',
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
