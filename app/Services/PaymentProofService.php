<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PaymentProofService
{
    /**
     * Direktori penyimpanan bukti pembayaran pada disk privat `local`.
     */
    public const STORAGE_DIRECTORY = 'payments';

    /**
     * Batas maksimum lebar/tinggi piksel bukti pembayaran agar teks struk tetap terbaca jelas.
     */
    public const MAX_DIMENSION = 1600;

    /**
     * Kualitas kompresi WebP (0-100).
     */
    public const WEBP_QUALITY = 82;

    /**
     * Daftar tipe MIME gambar yang diizinkan untuk bukti pembayaran.
     *
     * @var list<string>
     */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(public ImageOptimizationService $imageOptimizer) {}

    /**
     * Validasi, resize proporsional, hapus EXIF, konversi ke WebP, simpan ke disk privat `local`,
     * lalu bersihkan berkas bukti pembayaran lama bila pelanggan mengunggah ulang.
     *
     * @throws ValidationException
     */
    public function storeAsWebp(UploadedFile $file, ?string $oldPath = null, string $errorField = 'bukti_bayar'): string
    {
        $optimized = $this->imageOptimizer->optimizeUploadedFile(
            file: $file,
            maxDimension: self::MAX_DIMENSION,
            quality: self::WEBP_QUALITY,
            targetMime: 'image/webp',
            errorField: $errorField,
            allowedMimes: self::ALLOWED_MIMES,
        );

        $newPath = self::STORAGE_DIRECTORY.'/'.Str::uuid()->toString().'.webp';
        Storage::disk('local')->put($newPath, $optimized['bytes']);

        if (filled($oldPath) && $oldPath !== $newPath) {
            $this->deleteStoredProof($oldPath);
        }

        return $newPath;
    }

    /**
     * Hapus berkas bukti pembayaran lama secara aman hanya pada folder `payments/`.
     */
    public function deleteStoredProof(?string $path): void
    {
        if (blank($path) || str_contains($path, '..')) {
            return;
        }

        if (str_starts_with($path, self::STORAGE_DIRECTORY.'/')) {
            $disk = 'local';
            $relativePath = $path;
        } elseif (str_starts_with($path, '/storage/'.self::STORAGE_DIRECTORY.'/')) {
            $disk = 'public';
            $relativePath = substr($path, strlen('/storage/'));
        } else {
            return;
        }

        $storage = Storage::disk($disk);

        if ($storage->exists($relativePath)) {
            $storage->delete($relativePath);
        }
    }
}
