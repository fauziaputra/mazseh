<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DocumentVerificationStatusNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $status,
        public ?string $catatan = null,
    ) {}

    /**
     * Channel pengiriman notifikasi (siap ditambah WebPushChannel pada tahap PWA).
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Representasi payload terstruktur hasil verifikasi KTP & SIM pelanggan.
     *
     * @return array{
     *     type: string,
     *     level: string,
     *     title: string,
     *     message: string,
     *     url: string,
     *     action_label: string,
     *     status: string,
     *     catatan: string|null
     * }
     */
    public function toArray(object $notifiable): array
    {
        $trimmedNote = $this->catatan !== null ? trim($this->catatan) : null;

        if ($this->status === 'disetujui') {
            $message = 'Verifikasi dokumen KTP & SIM Anda telah disetujui.';

            if (filled($trimmedNote)) {
                $message .= ' Catatan: '.$trimmedNote;
            }

            return [
                'type' => 'document_verified',
                'level' => 'success',
                'title' => 'Dokumen KTP & SIM Disetujui',
                'message' => $message,
                'url' => route('profile.edit', [], false).'#dokumen-identitas',
                'action_label' => 'Lihat Profil',
                'status' => $this->status,
                'catatan' => $trimmedNote,
            ];
        }

        $reason = filled($trimmedNote)
            ? $trimmedNote
            : 'Mohon periksa kembali kejelasan foto KTP & SIM Anda lalu unggah ulang.';

        return [
            'type' => 'document_rejected',
            'level' => 'error',
            'title' => 'Dokumen KTP & SIM Ditolak',
            'message' => 'Verifikasi KTP & SIM Anda ditolak. Alasan: '.$reason,
            'url' => route('profile.edit', [], false).'#dokumen-identitas',
            'action_label' => 'Unggah Ulang Dokumen',
            'status' => $this->status,
            'catatan' => $trimmedNote,
        ];
    }
}
