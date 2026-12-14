<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DocumentReuploadRequestedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $catatan,
        public ?string $requestedByName = null,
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
     * Representasi payload terstruktur yang disimpan di tabel notifications.
     *
     * @return array{
     *     type: string,
     *     level: string,
     *     title: string,
     *     message: string,
     *     url: string,
     *     action_label: string,
     *     catatan: string,
     *     requested_by: string|null
     * }
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'document_reupload_requested',
            'level' => 'warning',
            'title' => 'Permintaan Unggah Ulang KTP & SIM',
            'message' => 'Staf meminta Anda mengunggah ulang foto KTP & SIM. Alasan: '.$this->catatan,
            'url' => route('profile.edit', [], false).'#dokumen-identitas',
            'action_label' => 'Unggah Ulang Sekarang',
            'catatan' => $this->catatan,
            'requested_by' => $this->requestedByName,
        ];
    }
}
