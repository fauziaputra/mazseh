<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountReactivationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Buat instance email tautan aktivasi kembali akun pelanggan.
     */
    public function __construct(
        public User $user,
        public string $reactivationUrl,
        public int $expiresInMinutes = 30,
    ) {}

    /**
     * Dapatkan amplop (subjek) email.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Tautan Aktivasi Kembali Akun MAZSEH Anda',
        );
    }

    /**
     * Dapatkan definisi konten view email.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.account.reactivation',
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
