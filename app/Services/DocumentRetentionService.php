<?php

namespace App\Services;

use App\Models\DocumentPelanggan;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Notifications\DocumentReuploadRequestedNotification;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class DocumentRetentionService
{
    /**
     * Masa retensi penyimpanan file fisik KTP & SIM setelah transaksi berakhir (dalam hari).
     */
    public const RETENTION_DAYS = 7;

    public function __construct(
        public DocumentSecurityService $documentSecurity,
        public ActivityLogService $activityLog,
    ) {}

    /**
     * Hapus file fisik KTP & SIM yang telah melewati masa retensi 7 hari dengan aturan Hybrid (Opsi B).
     *
     * @return array{checked: int, purged: int, kept_verified: int, reset_to_unuploaded: int}
     */
    public function purgeExpiredDocuments(?int $actorUserId = null, bool $dryRun = false): array
    {
        $cutoff = now()->subDays(self::RETENTION_DAYS);

        $documents = DocumentPelanggan::with('user')
            ->where(function (Builder $query): void {
                $query->whereNotNull('file_ktp')
                    ->orWhereNotNull('file_sim');
            })
            ->get();

        $checked = 0;
        $purged = 0;
        $keptVerified = 0;
        $resetToUnuploaded = 0;

        foreach ($documents as $doc) {
            if (! $doc->hasStoredFiles()) {
                continue;
            }

            $checked++;

            if (! $this->isEligibleForPurge($doc, $cutoff)) {
                continue;
            }

            $purged++;
            $wasApproved = $doc->status_verifikasi === 'disetujui';

            if ($wasApproved) {
                $keptVerified++;
            } else {
                $resetToUnuploaded++;
            }

            if (! $dryRun) {
                $this->documentSecurity->deleteStoredFile($doc->file_ktp);
                $this->documentSecurity->deleteStoredFile($doc->file_sim);

                $doc->file_ktp = null;
                $doc->file_sim = null;
                $doc->files_purged_at = now();

                if (! $wasApproved) {
                    $doc->status_verifikasi = 'belum_upload';
                }

                $doc->save();

                $this->activityLog->log(
                    'document_pelanggan',
                    'SYSTEM_MAINTENANCE',
                    "Auto-purge foto KTP/SIM pelanggan {$doc->user?->email} (status akhir: {$doc->status_verifikasi}).",
                    $actorUserId
                );
            }
        }

        return [
            'checked' => $checked,
            'purged' => $purged,
            'kept_verified' => $keptVerified,
            'reset_to_unuploaded' => $resetToUnuploaded,
        ];
    }

    /**
     * Periksa apakah file fisik dokumen pelanggan memenuhi syarat penghapusan otomatis retensi 7 hari.
     */
    public function isEligibleForPurge(DocumentPelanggan $document, Carbon $cutoff): bool
    {
        $hasActiveOrder = Transaksi::query()
            ->where('user_id', $document->user_id)
            ->whereIn('status_pesanan', Transaksi::ACTIVE_STATUSES)
            ->exists();

        if ($hasActiveOrder) {
            return false;
        }

        $hasPendingRefund = Pembayaran::query()
            ->where('status_refund', 'menunggu_proses')
            ->whereHas('transaksi', function (Builder $query) use ($document): void {
                $query->where('user_id', $document->user_id);
            })
            ->exists();

        if ($hasPendingRefund) {
            return false;
        }

        $closedOrders = Transaksi::query()
            ->where('user_id', $document->user_id)
            ->whereIn('status_pesanan', Transaksi::CLOSED_STATUSES)
            ->get(['waktu_selesai', 'tanggal_selesai', 'waktu_pesan']);

        /** @var Carbon|null $lastClosedAt */
        $lastClosedAt = null;

        foreach ($closedOrders as $order) {
            $closedAt = $order->waktu_selesai
                ?? $order->tanggal_selesai?->copy()->endOfDay()
                ?? $order->waktu_pesan;

            if ($closedAt !== null && ($lastClosedAt === null || $closedAt->greaterThan($lastClosedAt))) {
                $lastClosedAt = $closedAt;
            }
        }

        $docTimestamp = $document->updated_at ?? $document->created_at;

        if ($lastClosedAt !== null && $docTimestamp !== null) {
            $anchor = $lastClosedAt->greaterThan($docTimestamp) ? $lastClosedAt : $docTimestamp;
        } else {
            $anchor = $lastClosedAt ?? $docTimestamp;
        }

        return $anchor !== null && $anchor->lessThanOrEqualTo($cutoff);
    }

    /**
     * Minta pelanggan mengunggah ulang KTP & SIM, bersihkan file tersisa, reset status verifikasi, dan catat audit log.
     */
    public function requestReupload(DocumentPelanggan $document, User $actor, string $catatan): DocumentPelanggan
    {
        $document->loadMissing('user');

        $this->documentSecurity->deleteStoredFile($document->file_ktp);
        $this->documentSecurity->deleteStoredFile($document->file_sim);

        $trimmedNote = trim($catatan);

        $document->file_ktp = null;
        $document->file_sim = null;
        $document->status_verifikasi = 'belum_upload';
        $document->verified_at = null;
        $document->verified_by = null;
        $document->files_purged_at = null;
        $document->catatan_verifikasi = $trimmedNote;
        $document->save();

        $this->activityLog->log(
            'document_pelanggan',
            'UPDATE',
            "Meminta upload ulang dokumen KTP/SIM pelanggan {$document->user?->email}. Alasan: {$trimmedNote}",
            $actor->id
        );

        if ($document->user) {
            $document->user->notify(new DocumentReuploadRequestedNotification($trimmedNote, $actor->name));
        }

        return $document->fresh();
    }

    /**
     * Bangun tautan WhatsApp (wa.me) siap kirim untuk membantu staf menghubungi pelanggan agar mengunggah ulang dokumen.
     */
    public function buildReuploadWhatsappUrl(DocumentPelanggan $document, string $catatan): ?string
    {
        $document->loadMissing('user');
        $rawPhone = preg_replace('/\D+/', '', (string) ($document->user?->phone ?? ''));

        if ($rawPhone === null || $rawPhone === '') {
            return null;
        }

        if (str_starts_with($rawPhone, '0')) {
            $waNumber = '62'.substr($rawPhone, 1);
        } elseif (str_starts_with($rawPhone, '62')) {
            $waNumber = $rawPhone;
        } else {
            $waNumber = '62'.$rawPhone;
        }

        $customerName = $document->user?->name ?? 'Pelanggan';
        $profileUrl = route('profile.edit').'#dokumen-identitas';
        $text = "Halo {$customerName}, kami dari tim MAZSEH meminta Anda mengunggah ulang foto KTP & SIM. Alasan: ".trim($catatan).". Silakan unggah melalui halaman profil: {$profileUrl}";

        return 'https://wa.me/'.$waNumber.'?text='.rawurlencode($text);
    }
}
