<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountDeactivatedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Buat instance email pemberitahuan akun telah dinonaktifkan otomatis.
     */
    public function __construct(
        public User $user,
    ) {}

    /**
     * Dapatkan amplop (subjek) email.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Akun MAZSEH Anda Telah Dinonaktifkan Karena Tidak Aktif',
        );
    }

    /**
     * Dapatkan definisi konten view email.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.account.deactivated',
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
