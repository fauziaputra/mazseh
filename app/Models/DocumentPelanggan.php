<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPelanggan extends Model
{
    use HasFactory;

    protected $table = 'document_pelanggan';

    protected $primaryKey = 'id_dokumen';

    protected $fillable = [
        'user_id',
        'file_ktp',
        'file_sim',
        'status_verifikasi',
        'catatan_verifikasi',
        'verified_at',
        'verified_by',
        'files_purged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'files_purged_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke data pengguna pemilik dokumen.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Relasi ke staf yang memverifikasi dokumen pelanggan.
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by', 'id');
    }

    /**
     * Periksa apakah berkas fisik KTP atau SIM masih tersimpan.
     */
    public function hasStoredFiles(): bool
    {
        return filled($this->file_ktp) || filled($this->file_sim);
    }

    /**
     * Periksa apakah dokumen sudah disetujui namun file fisiknya telah dihapus otomatis demi privasi.
     */
    public function isVerifiedWithPurgedFiles(): bool
    {
        return $this->status_verifikasi === 'disetujui'
            && ! $this->hasStoredFiles()
            && $this->files_purged_at !== null;
    }

    /**
     * Periksa apakah pelanggan perlu segera mengunggah ulang KTP/SIM (ditolak atau diminta upload ulang staf).
     */
    public function needsCustomerReupload(): bool
    {
        return $this->status_verifikasi === 'ditolak'
            || ($this->status_verifikasi === 'belum_upload' && filled($this->catatan_verifikasi));
    }

    /**
     * Label status verifikasi yang mudah dibaca.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status_verifikasi) {
            'disetujui' => 'Disetujui',
            'menunggu_validasi' => 'Menunggu Validasi',
            'ditolak' => 'Ditolak',
            default => 'Belum Upload',
        };
    }

    /**
     * Kelas CSS badge untuk status verifikasi.
     */
    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status_verifikasi) {
            'disetujui' => 'green',
            'menunggu_validasi' => 'amber',
            'ditolak' => 'red',
            default => 'gray',
        };
    }
}
