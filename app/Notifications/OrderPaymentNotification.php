<?php

namespace App\Notifications;

use App\Models\Transaksi;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OrderPaymentNotification extends Notification
{
    use Queueable;

    public const TYPE_PAYMENT_PENDING = 'order_payment_pending';

    public const TYPE_PAYMENT_REMINDER = 'order_payment_reminder';

    public const TYPE_PAYMENT_REJECTED = 'order_payment_rejected';

    public const TYPE_PAYMENT_EXPIRED = 'order_payment_expired';

    /**
     * Daftar tipe notifikasi yang memerlukan tindakan pembayaran dari pelanggan.
     *
     * @var list<string>
     */
    public const ACTION_REQUIRED_TYPES = [
        self::TYPE_PAYMENT_PENDING,
        self::TYPE_PAYMENT_REMINDER,
        self::TYPE_PAYMENT_REJECTED,
    ];

    public function __construct(
        public Transaksi $transaksi,
        public string $eventType,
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
     * Representasi payload terstruktur notifikasi pembayaran pesanan pelanggan.
     *
     * @return array{
     *     type: string,
     *     level: string,
     *     level_label: string,
     *     title: string,
     *     message: string,
     *     url: string,
     *     action_label: string,
     *     transaksi_id: int,
     *     kode_booking: string,
     *     catatan: string|null
     * }
     */
    public function toArray(object $notifiable): array
    {
        $kode = (string) $this->transaksi->kode_booking;
        $carName = (string) ($this->transaksi->mobil?->merk_model ?? 'armada MAZSEH');
        $total = $this->transaksi->formatted_total;
        $deadline = $this->transaksi->batas_bayar_at?->translatedFormat('d M Y, H:i').' WIB';
        $hasDeadline = $this->transaksi->batas_bayar_at !== null;
        $trimmedNote = $this->catatan !== null && trim($this->catatan) !== '' ? trim($this->catatan) : null;
        $transaksiId = (int) $this->transaksi->id_transaksi;

        return match ($this->eventType) {
            self::TYPE_PAYMENT_REMINDER => [
                'type' => self::TYPE_PAYMENT_REMINDER,
                'level' => 'warning',
                'level_label' => 'Pengingat',
                'title' => "Segera Selesaikan Pembayaran ({$kode})",
                'message' => $hasDeadline
                    ? "Batas pembayaran pesanan {$carName} sebesar {$total} akan berakhir pada {$deadline}. Segera bayar agar jadwal tidak dibatalkan otomatis."
                    : "Pesanan {$carName} sebesar {$total} masih menunggu pembayaran Anda.",
                'url' => route('orders.payment', $transaksiId, false),
                'action_label' => 'Bayar Sekarang',
                'transaksi_id' => $transaksiId,
                'kode_booking' => $kode,
                'catatan' => $trimmedNote,
            ],
            self::TYPE_PAYMENT_REJECTED => [
                'type' => self::TYPE_PAYMENT_REJECTED,
                'level' => 'warning',
                'level_label' => 'Ditolak',
                'title' => "Pembayaran Ditolak ({$kode})",
                'message' => 'Bukti pembayaran Anda ditolak kasir: '
                    .($trimmedNote ?? 'bukti pembayaran tidak sesuai.')
                    .($hasDeadline ? " Batas pembayaran diperpanjang hingga {$deadline}." : ' Silakan kirim ulang konfirmasi pembayaran.'),
                'url' => route('orders.payment', $transaksiId, false),
                'action_label' => 'Kirim Ulang Pembayaran',
                'transaksi_id' => $transaksiId,
                'kode_booking' => $kode,
                'catatan' => $trimmedNote,
            ],
            self::TYPE_PAYMENT_EXPIRED => [
                'type' => self::TYPE_PAYMENT_EXPIRED,
                'level' => 'error',
                'level_label' => 'Kedaluwarsa',
                'title' => "Pesanan Dibatalkan Otomatis ({$kode})",
                'message' => "Pesanan {$carName} sebesar {$total} dibatalkan otomatis karena melewati batas waktu pembayaran. Silakan buat pesanan baru jika masih membutuhkan unit.",
                'url' => route('orders.show', $transaksiId, false),
                'action_label' => 'Lihat Pesanan',
                'transaksi_id' => $transaksiId,
                'kode_booking' => $kode,
                'catatan' => $trimmedNote,
            ],
            default => [
                'type' => self::TYPE_PAYMENT_PENDING,
                'level' => 'warning',
                'level_label' => 'Perlu Tindakan',
                'title' => "Menunggu Pembayaran ({$kode})",
                'message' => $hasDeadline
                    ? "Pesanan {$carName} sebesar {$total} berhasil dibuat. Selesaikan pembayaran sebelum {$deadline} agar jadwal terkunci."
                    : "Pesanan {$carName} sebesar {$total} berhasil dibuat dan menunggu pembayaran Anda.",
                'url' => route('orders.payment', $transaksiId, false),
                'action_label' => 'Bayar Sekarang',
                'transaksi_id' => $transaksiId,
                'kode_booking' => $kode,
                'catatan' => $trimmedNote,
            ],
        };
    }
}
