<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountInactivityWarningMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Buat instance email peringatan H-7 sebelum penonaktifan akun otomatis.
     */
    public function __construct(
        public User $user,
        public int $daysRemaining = 7,
    ) {}

    /**
     * Dapatkan amplop (subjek) email.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Peringatan: Akun MAZSEH Anda Akan Dinonaktifkan dalam {$this->daysRemaining} Hari",
        );
    }

    /**
     * Dapatkan definisi konten view email.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.account.inactivity-warning',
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
