<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PesanKontak extends Model
{
    protected $table = 'pesan_kontak';

    protected $primaryKey = 'id_pesan';

    /**
     * Daftar topik kontak resmi pada form Hubungi Kami.
     *
     * @var list<string>
     */
    public const ALLOWED_TOPICS = [
        'Pilihan mobil',
        'Pesanan saya',
        'Kerja sama',
        'Lainnya',
    ];

    /**
     * Daftar status tindak lanjut pesan kontak.
     *
     * @var list<string>
     */
    public const STATUSES = ['baru', 'dibaca', 'selesai'];

    protected $fillable = [
        'user_id',
        'nama',
        'email',
        'topik',
        'pesan',
        'status',
        'catatan_admin',
        'ditangani_oleh',
        'ditangani_at',
        'ip_address',
    ];

    /**
     * Konversi tipe atribut model pesan kontak.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ditangani_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke akun pengirim (jika pengirim login saat mengirim pesan).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Relasi ke staf admin yang menangani pesan.
     */
    public function penangan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditangani_oleh', 'id');
    }

    /**
     * Filter pesan yang masih berstatus baru (belum dibaca admin).
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('status', 'baru');
    }

    /**
     * Label status pesan yang ramah dibaca.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'baru' => 'Baru',
            'dibaca' => 'Dibaca',
            'selesai' => 'Selesai',
            default => ucfirst((string) $this->status),
        };
    }

    /**
     * Warna badge status sesuai palet UI MAZSEH.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'selesai' => 'green',
            'dibaca' => 'blue',
            default => 'amber',
        };
    }
}
