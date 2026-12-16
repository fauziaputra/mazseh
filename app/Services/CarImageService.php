<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CarImageService
{
    /**
     * Direktori penyimpanan foto armada pada disk `public`.
     */
    public const STORAGE_DIRECTORY = 'cars';

    /**
     * Awalan URL publik untuk foto armada yang dikelola oleh aplikasi.
     */
    public const STORAGE_PREFIX = '/storage/cars/';

    /**
     * Batas maksimum lebar/tinggi piksel foto armada hasil optimasi.
     */
    public const MAX_DIMENSION = 1200;

    /**
     * Kualitas kompresi WebP (0-100).
     */
    public const WEBP_QUALITY = 82;

    /**
     * Daftar tipe MIME gambar yang didukung untuk konversi otomatis ke WebP.
     *
     * @var list<string>
     */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
        'image/bmp',
        'image/avif',
    ];

    public function __construct(public ImageOptimizationService $imageOptimizer) {}

    /**
     * Validasi, optimasi dimensi, konversi foto mobil ke format WebP, simpan ke disk `public`, lalu hapus file lama jika dikelola aplikasi.
     *
     * @throws ValidationException
     */
    public function storeAsWebp(UploadedFile $file, ?string $oldPath = null, string $errorField = 'foto_mobil'): string
    {
        $optimized = $this->imageOptimizer->optimizeUploadedFile(
            file: $file,
            maxDimension: self::MAX_DIMENSION,
            quality: self::WEBP_QUALITY,
            targetMime: 'image/webp',
            errorField: $errorField,
            allowedMimes: self::ALLOWED_MIMES,
        );

        $relativePath = self::STORAGE_DIRECTORY.'/'.Str::uuid()->toString().'.webp';
        Storage::disk('public')->put($relativePath, $optimized['bytes']);

        $publicPath = '/storage/'.$relativePath;

        if (filled($oldPath) && $oldPath !== $publicPath) {
            $this->deleteManagedPhoto($oldPath);
        }

        return $publicPath;
    }

    /**
     * Hapus foto armada lama dari disk `public` hanya jika berada di direktori `/storage/cars/`.
     */
    public function deleteManagedPhoto(?string $path): void
    {
        if (blank($path) || ! str_starts_with($path, self::STORAGE_PREFIX)) {
            return;
        }

        $relativePath = substr($path, strlen('/storage/'));

        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return;
        }

        $storage = Storage::disk('public');

        if ($storage->exists($relativePath)) {
            $storage->delete($relativePath);
        }
    }
}
