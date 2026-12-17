<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaksi extends Model
{
    use HasFactory;

    /**
     * Batas maksimal perubahan jadwal (reschedule) per kode booking.
     */
    public const MAX_RESCHEDULE_COUNT = 2;

    /**
     * Status transaksi yang masih aktif berjalan.
     *
     * @var list<string>
     */
    public const ACTIVE_STATUSES = ['menunggu_pembayaran', 'dikonfirmasi', 'sedang_disewa'];

    /**
     * Status transaksi yang sudah ditutup/selesai.
     *
     * @var list<string>
     */
    public const CLOSED_STATUSES = ['selesai', 'dibatalkan'];

    /**
     * Alasan pembatalan otomatis saat pesanan melewati batas waktu pembayaran.
     */
    public const AUTO_EXPIRE_REASON = 'Pesanan dibatalkan otomatis karena melewati batas waktu pembayaran.';

    protected $table = 'transaksi';

    protected $primaryKey = 'id_transaksi';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'id_mobil',
        'tanggal_mulai',
        'tanggal_selesai',
        'total_harga',
        'status_pesanan',
        'reschedule_count',
        'alasan_batal',
        'latitude',
        'longitude',
        'titik_jemput',
        'waktu_pesan',
        'batas_bayar_at',
        'pengingat_bayar_at',
        'waktu_selesai',
        'kode_booking',
        'waktu_ambil',
        'metode_pengambilan',
        'opsi_pengemudi',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
            'waktu_pesan' => 'datetime',
            'batas_bayar_at' => 'datetime',
            'pengingat_bayar_at' => 'datetime',
            'waktu_selesai' => 'datetime',
            'total_harga' => 'decimal:2',
            'reschedule_count' => 'integer',
        ];
    }

    /**
     * Relasi ke penyewa / pengguna.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Relasi ke mobil yang disewa.
     */
    public function mobil(): BelongsTo
    {
        return $this->belongsTo(KatalogMobil::class, 'id_mobil', 'id_mobil');
    }

    /**
     * Relasi ke data pembayaran transaksi.
     */
    public function pembayaran(): HasOne
    {
        return $this->hasOne(Pembayaran::class, 'id_transaksi', 'id_transaksi');
    }

    /**
     * Hitung durasi hari sewa.
     */
    public function getDurationDaysAttribute(): int
    {
        if (! $this->tanggal_mulai || ! $this->tanggal_selesai) {
            return 1;
        }

        $start = Carbon::parse($this->tanggal_mulai);
        $end = Carbon::parse($this->tanggal_selesai);
        $diff = $start->diffInDays($end);

        return max(1, (int) $diff);
    }

    /**
     * Format total harga ke representasi Rupiah.
     */
    public function getFormattedTotalAttribute(): string
    {
        return 'Rp'.number_format((float) $this->total_harga, 0, ',', '.');
    }

    /**
     * Format status pesanan agar ramah pengguna.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_pesanan) {
            'menunggu_pembayaran' => 'Menunggu Pembayaran',
            'dikonfirmasi' => 'Dikonfirmasi',
            'sedang_disewa' => 'Sedang Disewa',
            'selesai' => 'Selesai',
            'dibatalkan' => 'Dibatalkan',
            default => ucfirst(str_replace('_', ' ', (string) $this->status_pesanan)),
        };
    }

    /**
     * Warna badge status pesanan.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status_pesanan) {
            'dikonfirmasi' => 'purple',
            'sedang_disewa' => 'blue',
            'selesai' => 'green',
            'menunggu_pembayaran' => 'amber',
            'dibatalkan' => 'red',
            default => 'blue',
        };
    }

    /**
     * Cek apakah transaksi memenuhi syarat untuk diubah jadwalnya (reschedule).
     */
    public function canBeRescheduled(): bool
    {
        return $this->status_pesanan === 'dikonfirmasi'
            && $this->pembayaran?->isPaid() === true
            && $this->pembayaran?->status_refund !== 'menunggu_proses'
            && (int) $this->reschedule_count < self::MAX_RESCHEDULE_COUNT;
    }

    /**
     * Cek apakah jadwal pengambilan unit tinggal kurang dari 24 jam dari sekarang.
     */
    public function isWithinTwentyFourHoursOfPickup(): bool
    {
        if (! $this->tanggal_mulai) {
            return false;
        }

        $pickupTime = trim((string) ($this->waktu_ambil ?: '09:00'));
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $pickupAt = Carbon::parse($this->tanggal_mulai->format('Y-m-d').' '.$pickupTime, $timezone);

        return now($timezone)->diffInHours($pickupAt, false) < 24;
    }

    /**
     * Cek apakah pesanan sedang memiliki tenggat pembayaran aktif yang harus segera diselesaikan pelanggan.
     */
    public function hasActivePaymentDeadline(): bool
    {
        if ($this->status_pesanan !== 'menunggu_pembayaran' || $this->batas_bayar_at === null) {
            return false;
        }

        if ($this->pembayaran?->isPaid() || $this->pembayaran?->isAwaitingVerification()) {
            return false;
        }

        return true;
    }

    /**
     * Cek apakah pesanan sudah melewati batas waktu pembayaran dan layak dibatalkan otomatis.
     */
    public function isPaymentExpired(): bool
    {
        return $this->hasActivePaymentDeadline() && $this->batas_bayar_at->lte(now());
    }
}
