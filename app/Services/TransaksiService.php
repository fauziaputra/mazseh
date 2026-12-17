<?php

namespace App\Services;

use App\Models\KatalogMobil;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TransaksiService
{
    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Buat pesanan sewa dan record pembayaran awal secara atomik dengan Optimistic Locking.
     *
     * @param  array{
     *     start: string,
     *     end: string,
     *     waktu_ambil?: string|null,
     *     opsi_pengemudi?: string|null,
     *     metode_pengambilan?: string|null,
     *     titik_jemput?: string|null,
     *     latitude?: string|null,
     *     longitude?: string|null,
     *     catatan?: string|null,
     *     metode_pembayaran?: string|null,
     *     referensi_pembayaran?: string|null,
     *     versi?: int|string|null,
     *     langsung_lunas?: bool|int|string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function createBooking(User $user, KatalogMobil $car, array $data, ?int $kasirId = null): Transaksi
    {
        return DB::transaction(function () use ($user, $car, $data, $kasirId): Transaksi {
            $currentCar = KatalogMobil::where('id_mobil', $car->id_mobil)->firstOrFail();

            $this->expireOverdueOrdersForCar($currentCar->id_mobil);

            if (! $currentCar->isAvailableForDates((string) $data['start'], (string) $data['end'])) {
                throw ValidationException::withMessages([
                    'start' => 'Maaf, unit tidak tersedia pada rentang tanggal tersebut.',
                ]);
            }

            $expectedVersion = (int) ($data['versi'] ?? $currentCar->versi);
            $updatedRows = KatalogMobil::where('id_mobil', $currentCar->id_mobil)
                ->where('versi', $expectedVersion)
                ->update(['versi' => $expectedVersion + 1]);

            if ($updatedRows === 0) {
                throw ValidationException::withMessages([
                    'mobil' => 'Data armada baru saja diperbarui oleh transaksi lain. Silakan coba lagi.',
                ]);
            }

            $startDate = Carbon::parse((string) $data['start']);
            $endDate = Carbon::parse((string) $data['end']);
            $days = max(1, (int) $startDate->diffInDays($endDate));
            $opsiPengemudi = (string) ($data['opsi_pengemudi'] ?? 'Lepas kunci');
            $driverFee = $opsiPengemudi === 'Dengan sopir' ? 200000 : 0;
            $totalHarga = ((float) $currentCar->harga_sewa + $driverFee) * $days;

            do {
                $kodeBooking = 'MZS-'.strtoupper(Str::random(6));
            } while (Transaksi::where('kode_booking', $kodeBooking)->exists());

            $langsungLunas = ! empty($data['langsung_lunas']);
            $statusPesanan = $langsungLunas ? 'dikonfirmasi' : 'menunggu_pembayaran';
            $statusPembayaran = $langsungLunas ? 'lunas' : 'pending';

            $transaksi = Transaksi::create([
                'user_id' => $user->id,
                'id_mobil' => $currentCar->id_mobil,
                'kode_booking' => $kodeBooking,
                'tanggal_mulai' => $data['start'],
                'tanggal_selesai' => $data['end'],
                'waktu_ambil' => $data['waktu_ambil'] ?? '09:00',
                'opsi_pengemudi' => $opsiPengemudi,
                'metode_pengambilan' => $data['metode_pengambilan'] ?? 'Ambil di pool MAZSEH',
                'titik_jemput' => $data['titik_jemput'] ?? 'Pool MAZSEH Klaten',
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'total_harga' => $totalHarga,
                'status_pesanan' => $statusPesanan,
                'catatan' => $data['catatan'] ?? null,
                'waktu_pesan' => now(),
                'batas_bayar_at' => $langsungLunas ? null : $this->nextPaymentDeadline(),
            ]);

            Pembayaran::create([
                'id_transaksi' => $transaksi->id_transaksi,
                'kasir_id' => $langsungLunas ? $kasirId : null,
                'jumlah_bayar' => $totalHarga,
                'status_pembayaran' => $statusPembayaran,
                'metode_pembayaran' => $data['metode_pembayaran'] ?? 'Transfer bank',
                'referensi_pembayaran' => $data['referensi_pembayaran'] ?? null,
                'waktu_bayar' => $langsungLunas ? now() : null,
                'waktu_verifikasi' => $langsungLunas ? now() : null,
            ]);

            $this->activityLog->log(
                'transaksi',
                'INSERT',
                "Membuat pesanan {$kodeBooking} untuk unit {$currentCar->merk_model} ({$currentCar->plat_nomor}).",
                $kasirId ?? $user->id
            );

            return $transaksi->load(['mobil', 'pembayaran', 'user']);
        });
    }

    /**
     * Verifikasi pembayaran pelanggan (setujui atau tolak) secara atomik.
     */
    public function verifyPayment(Pembayaran $pembayaran, User $verifier, bool $disetujui, ?string $catatan = null): Pembayaran
    {
        $updatedPayment = DB::transaction(function () use ($pembayaran, $verifier, $disetujui, $catatan): Pembayaran {
            $lockedPayment = Pembayaran::with('transaksi')->lockForUpdate()->findOrFail($pembayaran->id_pembayaran);
            $kodeBooking = $lockedPayment->transaksi?->kode_booking ?? '#'.$lockedPayment->id_transaksi;

            if ($disetujui === true) {
                $lockedPayment->status_pembayaran = 'lunas';
                $lockedPayment->kasir_id = $verifier->id;
                $lockedPayment->waktu_bayar = $lockedPayment->waktu_bayar ?? now();
                $lockedPayment->waktu_verifikasi = now();
                $lockedPayment->catatan_kasir = $catatan;
                $lockedPayment->save();

                if ($lockedPayment->transaksi && $lockedPayment->transaksi->status_pesanan === 'menunggu_pembayaran') {
                    $lockedPayment->transaksi->update(['status_pesanan' => 'dikonfirmasi']);
                }

                $suffix = $catatan ? " ({$catatan})" : '';
                $keterangan = "Menyetujui pembayaran transaksi {$kodeBooking} sebesar {$lockedPayment->formatted_amount}{$suffix}.";
            } else {
                $lockedPayment->status_pembayaran = 'gagal';
                $lockedPayment->kasir_id = $verifier->id;
                $lockedPayment->waktu_verifikasi = now();
                $lockedPayment->catatan_kasir = $catatan;
                $lockedPayment->save();

                if ($lockedPayment->transaksi && $lockedPayment->transaksi->status_pesanan === 'menunggu_pembayaran') {
                    $lockedPayment->transaksi->update([
                        'batas_bayar_at' => $this->nextPaymentDeadline(),
                    ]);
                }

                $suffix = $catatan ? ": {$catatan}" : '.';
                $keterangan = "Menolak pembayaran transaksi {$kodeBooking}{$suffix}";
            }

            $this->activityLog->log('pembayaran', 'UPDATE', $keterangan, $verifier->id);

            return $lockedPayment->fresh(['transaksi', 'kasir']);
        });

        $pembayaran->refresh();

        return $updatedPayment;
    }

    /**
     * Proses serah-terima kunci unit kepada pelanggan.
     *
     * @throws ValidationException
     */
    public function handoverUnit(Transaksi $transaksi, User $actor): Transaksi
    {
        $updatedOrder = DB::transaction(function () use ($transaksi, $actor): Transaksi {
            $order = Transaksi::with(['pembayaran', 'mobil'])->lockForUpdate()->findOrFail($transaksi->id_transaksi);

            if ($order->status_pesanan !== 'dikonfirmasi' || $order->pembayaran?->status_pembayaran !== 'lunas') {
                throw ValidationException::withMessages([
                    'transaksi' => 'Serah-terima unit hanya dapat dilakukan untuk pesanan yang sudah dikonfirmasi dan lunas.',
                ]);
            }

            $order->update(['status_pesanan' => 'sedang_disewa']);

            if ($order->mobil) {
                $order->mobil->update([
                    'status_ketersediaan' => 'disewakan',
                    'versi' => $order->mobil->versi + 1,
                ]);
            }

            $this->activityLog->log(
                'transaksi',
                'UPDATE',
                "Serah-terima unit {$order->mobil?->merk_model} untuk pesanan {$order->kode_booking}.",
                $actor->id
            );

            return $order->fresh(['mobil', 'pembayaran', 'user']);
        });

        $transaksi->refresh();

        return $updatedOrder;
    }

    /**
     * Proses pengembalian unit dari pelanggan ke pool.
     *
     * @throws ValidationException
     */
    public function returnUnit(Transaksi $transaksi, User $actor): Transaksi
    {
        $updatedOrder = DB::transaction(function () use ($transaksi, $actor): Transaksi {
            $order = Transaksi::with(['mobil', 'pembayaran'])->lockForUpdate()->findOrFail($transaksi->id_transaksi);

            if ($order->status_pesanan !== 'sedang_disewa') {
                throw ValidationException::withMessages([
                    'transaksi' => 'Pengembalian unit hanya dapat dilakukan untuk pesanan yang berstatus sedang disewa.',
                ]);
            }

            $order->update([
                'status_pesanan' => 'selesai',
                'waktu_selesai' => now(),
            ]);

            if ($order->mobil) {
                $order->mobil->update([
                    'status_ketersediaan' => 'tersedia',
                    'versi' => $order->mobil->versi + 1,
                ]);
            }

            $this->activityLog->log(
                'transaksi',
                'UPDATE',
                "Pengembalian unit {$order->mobil?->merk_model} untuk pesanan {$order->kode_booking}.",
                $actor->id
            );

            return $order->fresh(['mobil', 'pembayaran', 'user']);
        });

        $transaksi->refresh();

        return $updatedOrder;
    }

    /**
     * Batalkan pesanan dan aktifkan status refund otomatis bila pembayaran sudah lunas.
     *
     * @throws ValidationException
     */
    public function cancelOrder(Transaksi $transaksi, string $alasanBatal, ?User $actor = null): Transaksi
    {
        $updatedOrder = DB::transaction(function () use ($transaksi, $alasanBatal, $actor): Transaksi {
            $order = Transaksi::with(['mobil', 'pembayaran'])->lockForUpdate()->findOrFail($transaksi->id_transaksi);

            if (in_array($order->status_pesanan, ['selesai', 'dibatalkan'], true)) {
                throw ValidationException::withMessages([
                    'status_pesanan' => 'Pesanan yang sudah selesai atau dibatalkan tidak dapat dibatalkan kembali.',
                ]);
            }

            if ($order->status_pesanan === 'sedang_disewa' && $order->mobil) {
                $order->mobil->update([
                    'status_ketersediaan' => 'tersedia',
                    'versi' => $order->mobil->versi + 1,
                ]);
            }

            $order->update([
                'status_pesanan' => 'dibatalkan',
                'alasan_batal' => $alasanBatal,
                'waktu_selesai' => now(),
            ]);

            if (
                $order->pembayaran
                && $order->pembayaran->status_pembayaran === 'lunas'
                && ((float) $order->pembayaran->jumlah_bayar - (float) $order->pembayaran->jumlah_refund) > 0
            ) {
                $order->pembayaran->update([
                    'status_refund' => 'menunggu_proses',
                ]);
            }

            $this->activityLog->log(
                'transaksi',
                'UPDATE',
                "Membatalkan pesanan {$order->kode_booking}. Alasan: {$alasanBatal}",
                $actor?->id
            );

            return $order->fresh(['mobil', 'pembayaran', 'user']);
        });

        $transaksi->refresh();

        return $updatedOrder;
    }

    /**
     * Proses pencairan refund untuk pembayaran yang berstatus menunggu proses refund.
     *
     * @throws ValidationException
     */
    public function processRefund(
        Pembayaran $pembayaran,
        float $jumlahRefund,
        User $actor,
        ?string $metodeRefund = null,
        ?string $catatan = null
    ): Pembayaran {
        $updatedPayment = DB::transaction(function () use ($pembayaran, $jumlahRefund, $actor, $metodeRefund, $catatan): Pembayaran {
            $payment = Pembayaran::with('transaksi')->lockForUpdate()->findOrFail($pembayaran->id_pembayaran);

            if ($payment->status_refund !== 'menunggu_proses') {
                throw ValidationException::withMessages([
                    'status_refund' => 'Pembayaran ini tidak sedang menunggu proses refund.',
                ]);
            }

            $maxRefund = $payment->remaining_refundable_amount;

            if ($jumlahRefund <= 0 || $jumlahRefund > $maxRefund) {
                throw ValidationException::withMessages([
                    'jumlah_refund' => 'Nominal refund harus lebih dari 0 dan tidak melebihi sisa hak refund (Rp'.number_format($maxRefund, 0, ',', '.').').',
                ]);
            }

            $resolvedMethod = $metodeRefund !== null && trim($metodeRefund) !== ''
                ? trim($metodeRefund)
                : ($payment->metode_pembayaran === 'Tunai di kasir' ? 'Tunai di kasir' : 'Transfer bank');

            if (! in_array($resolvedMethod, Pembayaran::REFUND_METHODS, true)) {
                throw ValidationException::withMessages([
                    'metode_refund' => 'Metode refund harus Transfer bank, Tunai di kasir, atau E-Wallet.',
                ]);
            }

            $formattedRefund = 'Rp'.number_format($jumlahRefund, 0, ',', '.');
            $trimmedNote = $catatan !== null ? trim($catatan) : '';
            $methodTag = "[Via {$resolvedMethod}]";
            $refundNoteEntry = $trimmedNote !== ''
                ? "{$methodTag} {$trimmedNote}"
                : "Refund {$formattedRefund} {$methodTag}";

            $existingNote = trim((string) ($payment->catatan_kasir ?? ''));
            $updatePayload = [
                'jumlah_refund' => (float) $payment->jumlah_refund + $jumlahRefund,
                'status_refund' => 'selesai',
                'metode_refund' => $resolvedMethod,
                'waktu_refund' => now(),
                'kasir_id' => $actor->id,
                'catatan_kasir' => $existingNote !== ''
                    ? $existingNote.' | '.$refundNoteEntry
                    : $refundNoteEntry,
            ];

            $payment->update($updatePayload);

            $kodeBooking = $payment->transaksi?->kode_booking ?? '#'.$payment->id_transaksi;

            $this->activityLog->log(
                'pembayaran',
                'UPDATE',
                "Memproses refund sebesar {$formattedRefund} via {$resolvedMethod} untuk pesanan {$kodeBooking}.",
                $actor->id
            );

            return $payment->fresh(['transaksi', 'kasir']);
        });

        $pembayaran->refresh();

        return $updatedPayment;
    }

    /**
     * Ubah jadwal sewa (tanggal/jam & durasi) untuk pesanan yang sudah dikonfirmasi dan lunas.
     *
     * @param  array{
     *     start: string,
     *     end: string,
     *     waktu_ambil: string,
     *     alasan_reschedule: string,
     *     konfirmasi_bayar_selisih?: bool|int|string|null,
     *     versi?: int|string|null
     * }  $data
     * @return array{
     *     transaksi: Transaksi,
     *     selisih_harga: float,
     *     perlu_refund: bool
     * }
     *
     * @throws ValidationException
     */
    public function rescheduleOrder(Transaksi $transaksi, array $data, User $actor): array
    {
        $result = DB::transaction(function () use ($transaksi, $data, $actor): array {
            $order = Transaksi::with(['mobil', 'pembayaran', 'user'])
                ->lockForUpdate()
                ->findOrFail($transaksi->id_transaksi);

            if ($order->status_pesanan !== 'dikonfirmasi' || ! $order->pembayaran?->isPaid()) {
                throw ValidationException::withMessages([
                    'transaksi' => 'Ubah jadwal hanya dapat dilakukan untuk pesanan berstatus Dikonfirmasi dan sudah Lunas.',
                ]);
            }

            if ($order->pembayaran->status_refund === 'menunggu_proses') {
                throw ValidationException::withMessages([
                    'transaksi' => 'Selesaikan dulu proses refund yang sedang menunggu sebelum mengubah jadwal lagi.',
                ]);
            }

            if ((int) $order->reschedule_count >= Transaksi::MAX_RESCHEDULE_COUNT) {
                throw ValidationException::withMessages([
                    'transaksi' => 'Batas maksimal ubah jadwal (2 kali) untuk pesanan ini telah tercapai.',
                ]);
            }

            $oldStart = $order->tanggal_mulai->toDateString();
            $oldEnd = $order->tanggal_selesai->toDateString();
            $oldTime = trim((string) $order->waktu_ambil);

            $newStart = Carbon::parse((string) $data['start'])->toDateString();
            $newEnd = Carbon::parse((string) $data['end'])->toDateString();
            $newTime = trim((string) $data['waktu_ambil']);

            if ($oldStart === $newStart && $oldEnd === $newEnd && $oldTime === $newTime) {
                throw ValidationException::withMessages([
                    'start' => 'Jadwal baru sama dengan jadwal saat ini.',
                ]);
            }

            $currentCar = KatalogMobil::where('id_mobil', $order->id_mobil)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $currentCar->isAvailableForDates($newStart, $newEnd, $order->id_transaksi)) {
                throw ValidationException::withMessages([
                    'start' => "Unit {$currentCar->merk_model} tidak tersedia pada rentang tanggal tersebut.",
                ]);
            }

            $expectedVersion = isset($data['versi']) && $data['versi'] !== ''
                ? (int) $data['versi']
                : (int) $currentCar->versi;

            $updatedRows = KatalogMobil::where('id_mobil', $currentCar->id_mobil)
                ->where('versi', $expectedVersion)
                ->update(['versi' => $expectedVersion + 1]);

            if ($updatedRows === 0) {
                throw ValidationException::withMessages([
                    'mobil' => 'Data armada baru saja diperbarui oleh transaksi lain. Silakan coba lagi.',
                ]);
            }

            $oldDays = max(1, (int) Carbon::parse($oldStart)->diffInDays(Carbon::parse($oldEnd)));
            $lockedDailyRate = round((float) $order->total_harga / $oldDays, 2);
            $days = max(1, (int) Carbon::parse($newStart)->diffInDays(Carbon::parse($newEnd)));
            $newTotalHarga = $days === $oldDays
                ? round((float) $order->total_harga, 2)
                : round($lockedDailyRate * $days, 2);

            $payment = Pembayaran::lockForUpdate()->findOrFail($order->pembayaran->id_pembayaran);
            $netPaid = max(0.0, (float) $payment->jumlah_bayar - (float) $payment->jumlah_refund);
            $selisihHarga = round($newTotalHarga - $netPaid, 2);
            $perluRefund = false;

            if ($selisihHarga > 0) {
                if (empty($data['konfirmasi_bayar_selisih'])) {
                    throw ValidationException::withMessages([
                        'konfirmasi_bayar_selisih' => 'Konfirmasi penerimaan selisih pembayaran sebesar Rp'.number_format($selisihHarga, 0, ',', '.').' wajib dicentang sebelum menyimpan.',
                    ]);
                }

                $payment->update([
                    'jumlah_bayar' => (float) $payment->jumlah_bayar + $selisihHarga,
                    'kasir_id' => $actor->id,
                    'catatan_kasir' => trim(($payment->catatan_kasir ? $payment->catatan_kasir.' | ' : '').'Tambahan bayar reschedule +Rp'.number_format($selisihHarga, 0, ',', '.')),
                ]);
            } elseif ($selisihHarga < 0) {
                $kelebihanBayar = abs($selisihHarga);
                $perluRefund = true;

                $payment->update([
                    'status_refund' => 'menunggu_proses',
                    'catatan_kasir' => trim(($payment->catatan_kasir ? $payment->catatan_kasir.' | ' : '').'Selisih refund reschedule Rp'.number_format($kelebihanBayar, 0, ',', '.')),
                ]);
            }

            $alasan = trim((string) $data['alasan_reschedule']);
            $nextRescheduleNumber = (int) $order->reschedule_count + 1;
            $summaryLine = "[Reschedule #{$nextRescheduleNumber} ".now()->format('d/m/Y H:i')."] {$oldStart} s/d {$oldEnd} ({$oldTime}) -> {$newStart} s/d {$newEnd} ({$newTime}). Alasan: {$alasan}";
            $existingNotes = trim((string) ($order->catatan ?? ''));
            $updatedNotes = $existingNotes !== '' ? $existingNotes."\n".$summaryLine : $summaryLine;

            $order->update([
                'tanggal_mulai' => $newStart,
                'tanggal_selesai' => $newEnd,
                'waktu_ambil' => $newTime,
                'total_harga' => $newTotalHarga,
                'reschedule_count' => $nextRescheduleNumber,
                'catatan' => $updatedNotes,
            ]);

            $infoSelisih = match (true) {
                $selisihHarga > 0 => ' Tambahan bayar: Rp'.number_format($selisihHarga, 0, ',', '.').'.',
                $selisihHarga < 0 => ' Kelebihan bayar masuk antrean refund: Rp'.number_format(abs($selisihHarga), 0, ',', '.').'.',
                default => '',
            };

            $this->activityLog->log(
                'transaksi',
                'UPDATE',
                "Reschedule pesanan {$order->kode_booking} dari {$oldStart}..{$oldEnd} ({$oldTime}) ke {$newStart}..{$newEnd} ({$newTime}).{$infoSelisih} Alasan: {$alasan}",
                $actor->id
            );

            return [
                'transaksi' => $order->fresh(['mobil', 'pembayaran', 'user']),
                'selisih_harga' => $selisihHarga,
                'perlu_refund' => $perluRefund,
            ];
        });

        $transaksi->refresh();

        return $result;
    }

    /**
     * Batalkan otomatis satu pesanan apabila telah melewati batas waktu pembayaran dan belum menunggu verifikasi.
     */
    public function expireOrderIfOverdue(Transaksi $transaksi): bool
    {
        $expired = DB::transaction(function () use ($transaksi): bool {
            $locked = Transaksi::with('pembayaran')
                ->lockForUpdate()
                ->find($transaksi->id_transaksi);

            if (! $locked || ! $locked->isPaymentExpired()) {
                return false;
            }

            $locked->update([
                'status_pesanan' => 'dibatalkan',
                'alasan_batal' => Transaksi::AUTO_EXPIRE_REASON,
                'waktu_selesai' => now(),
            ]);

            $this->activityLog->log(
                'transaksi',
                'UPDATE',
                "Membatalkan otomatis pesanan {$locked->kode_booking} karena melewati batas waktu pembayaran.",
                null
            );

            return true;
        });

        if ($expired) {
            $transaksi->refresh();
            $transaksi->loadMissing(['mobil', 'pembayaran', 'user']);
        }

        return $expired;
    }

    /**
     * Batalkan otomatis pesanan kedaluwarsa yang masih mengunci satu unit armada tertentu.
     */
    public function expireOverdueOrdersForCar(int $carId): int
    {
        $candidates = $this->overdueOrdersQuery()
            ->where('id_mobil', $carId)
            ->get();

        $expired = 0;
        foreach ($candidates as $order) {
            if ($this->expireOrderIfOverdue($order)) {
                $expired++;
            }
        }

        return $expired;
    }

    /**
     * Batalkan otomatis seluruh pesanan belum dibayar yang telah melewati batas waktu pembayaran.
     *
     * @return array{checked: int, expired: int}
     */
    public function expireOverdueOrders(bool $dryRun = false): array
    {
        $candidates = $this->overdueOrdersQuery()->get();

        if ($dryRun) {
            return [
                'checked' => $candidates->count(),
                'expired' => $candidates->count(),
            ];
        }

        $expired = 0;
        foreach ($candidates as $order) {
            if ($this->expireOrderIfOverdue($order)) {
                $expired++;
            }
        }

        return [
            'checked' => $candidates->count(),
            'expired' => $expired,
        ];
    }

    /**
     * Hitung timestamp tenggat pembayaran baru berdasarkan konfigurasi durasi (jam).
     */
    private function nextPaymentDeadline(): Carbon
    {
        $hours = max(1, (int) config('mazseh.payment_expiry_hours', 12));

        return now()->addHours($hours);
    }

    /**
     * Bangun query transaksi yang melewati batas waktu pembayaran dan belum menunggu verifikasi kasir.
     *
     * @return Builder<Transaksi>
     */
    private function overdueOrdersQuery(): Builder
    {
        return Transaksi::query()
            ->with('pembayaran')
            ->where('status_pesanan', 'menunggu_pembayaran')
            ->whereNotNull('batas_bayar_at')
            ->where('batas_bayar_at', '<=', now())
            ->whereDoesntHave('pembayaran', function (Builder $query): void {
                $query->where('status_pembayaran', 'lunas')
                    ->orWhere(function (Builder $awaiting): void {
                        $awaiting->where('status_pembayaran', 'pending')
                            ->whereNotNull('waktu_bayar');
                    });
            });
    }
}
