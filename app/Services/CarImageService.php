<?php

namespace App\Services;

use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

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

    /**
     * Validasi, optimasi dimensi, konversi foto mobil ke format WebP, simpan ke disk `public`, lalu hapus file lama jika dikelola aplikasi.
     *
     * @throws ValidationException
     */
    public function storeAsWebp(UploadedFile $file, ?string $oldPath = null, string $errorField = 'foto_mobil'): string
    {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $errorField => 'Berkas foto mobil tidak dapat dibaca.',
            ]);
        }

        $rawBytes = file_get_contents($realPath);

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                $errorField => 'Berkas foto mobil kosong atau rusak.',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);

        if (! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                $errorField => 'Foto mobil harus berupa berkas gambar yang valid (JPG, PNG, atau WebP).',
            ]);
        }

        $webpBytes = $this->convertToWebpBytes($rawBytes, $realPath, $detectedMime, $errorField);

        $relativePath = self::STORAGE_DIRECTORY.'/'.Str::uuid()->toString().'.webp';
        Storage::disk('public')->put($relativePath, $webpBytes);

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

    /**
     * Decode gambar lewat PHP GD, koreksi orientasi EXIF, resize proporsional, lalu encode menjadi WebP.
     *
     * @throws ValidationException
     */
    private function convertToWebpBytes(string $rawBytes, string $realPath, string $mime, string $errorField): string
    {
        if (! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                $errorField => 'Server belum mendukung konversi gambar WebP.',
            ]);
        }

        $image = $this->createGdImage($rawBytes, $realPath, $mime);

        if ($image === false) {
            throw ValidationException::withMessages([
                $errorField => 'Berkas foto mobil tidak valid atau rusak.',
            ]);
        }

        $image = $this->normalizeExifOrientation($image, $realPath, $mime);

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $image = $this->resizeIfNeeded($image);

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();

        try {
            $encoded = imagewebp($image, null, self::WEBP_QUALITY);
            $webpBytes = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }

        unset($image);

        if (! $encoded || $webpBytes === '') {
            throw ValidationException::withMessages([
                $errorField => 'Gagal mengonversi foto mobil ke format WebP.',
            ]);
        }

        return $webpBytes;
    }

    /**
     * Buat instance GdImage dari byte mentah dengan dukungan fallback AVIF.
     */
    private function createGdImage(string $rawBytes, string $realPath, string $mime): GdImage|false
    {
        $image = @imagecreatefromstring($rawBytes);

        if ($image !== false) {
            return $image;
        }

        if ($mime === 'image/avif' && function_exists('imagecreatefromavif')) {
            return @imagecreatefromavif($realPath);
        }

        return false;
    }

    /**
     * Sesuaikan orientasi foto JPEG berdasarkan metadata EXIF agar tidak terbalik saat ditampilkan.
     */
    private function normalizeExifOrientation(GdImage $image, string $realPath, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($realPath);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $image;
        }

        $angle = match ((int) $exif['Orientation']) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated !== false ? $rotated : $image;
    }

    /**
     * Perkecil dimensi gambar secara proporsional jika melebihi batas maksimum tanpa memperbesar gambar kecil.
     */
    private function resizeIfNeeded(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width <= self::MAX_DIMENSION && $height <= self::MAX_DIMENSION) {
            return $image;
        }

        $scale = min(self::MAX_DIMENSION / $width, self::MAX_DIMENSION / $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($resized === false) {
            return $image;
        }

        imagealphablending($resized, false);
        imagesavealpha($resized, true);

        $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);

        if ($transparent !== false) {
            imagefilledrectangle($resized, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        unset($image);

        return $resized;
    }
}
