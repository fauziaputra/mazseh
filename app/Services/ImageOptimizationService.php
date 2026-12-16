<?php

namespace App\Services;

use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class ImageOptimizationService
{
    /**
     * Daftar tipe MIME gambar bawaan yang didukung untuk optimasi melalui PHP GD.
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
     * Validasi berkas unggahan, koreksi orientasi EXIF, resize proporsional (downscale-only),
     * lalu encode ulang ke format target untuk menghapus seluruh metadata EXIF.
     *
     * @param  list<string>  $allowedMimes
     * @return array{bytes: string, mime: string, width: int, height: int}
     *
     * @throws ValidationException
     */
    public function optimizeUploadedFile(
        UploadedFile $file,
        int $maxDimension,
        int $quality = 82,
        string $targetMime = 'image/webp',
        string $errorField = 'file',
        array $allowedMimes = self::ALLOWED_MIMES,
    ): array {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $errorField => 'Berkas gambar tidak dapat dibaca.',
            ]);
        }

        $rawBytes = file_get_contents($realPath);

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                $errorField => 'Berkas gambar kosong atau rusak.',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);

        if (! in_array($detectedMime, $allowedMimes, true)) {
            throw ValidationException::withMessages([
                $errorField => 'Format gambar harus JPG, PNG, atau WebP yang valid.',
            ]);
        }

        if ($targetMime === 'image/webp' && ! function_exists('imagewebp')) {
            throw ValidationException::withMessages([
                $errorField => 'Server belum mendukung konversi gambar WebP.',
            ]);
        }

        $image = $this->createGdImage($rawBytes, $realPath, $detectedMime);

        if ($image === false) {
            throw ValidationException::withMessages([
                $errorField => 'Berkas gambar tidak valid atau rusak.',
            ]);
        }

        $image = $this->normalizeExifOrientation($image, $realPath, $detectedMime);

        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        $image = $this->resizeIfNeeded($image, $maxDimension);
        $finalWidth = imagesx($image);
        $finalHeight = imagesy($image);

        $encodedBytes = $this->encodeImage($image, $targetMime, $quality, $errorField);
        unset($image);

        return [
            'bytes' => $encodedBytes,
            'mime' => $targetMime,
            'width' => $finalWidth,
            'height' => $finalHeight,
        ];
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

        if ($rotated === false) {
            return $image;
        }

        unset($image);

        return $rotated;
    }

    /**
     * Perkecil dimensi gambar secara proporsional jika melebihi batas maksimum tanpa memperbesar gambar kecil.
     */
    private function resizeIfNeeded(GdImage $image, int $maxDimension): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($maxDimension <= 0 || ($width <= $maxDimension && $height <= $maxDimension)) {
            return $image;
        }

        $scale = min($maxDimension / $width, $maxDimension / $height);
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

    /**
     * Encode instance GdImage menjadi byte gambar pada format target sambil menghapus seluruh metadata EXIF.
     *
     * @throws ValidationException
     */
    private function encodeImage(GdImage $image, string $targetMime, int $quality, string $errorField): string
    {
        $outputImage = $image;
        $ownsOutputImage = false;

        if ($targetMime === 'image/jpeg') {
            $width = imagesx($image);
            $height = imagesy($image);
            $flattened = imagecreatetruecolor($width, $height);

            if ($flattened !== false) {
                $white = imagecolorallocate($flattened, 255, 255, 255);

                if ($white !== false) {
                    imagefilledrectangle($flattened, 0, 0, $width, $height, $white);
                }

                imagecopy($flattened, $image, 0, 0, 0, 0, $width, $height);
                $outputImage = $flattened;
                $ownsOutputImage = true;
            }
        } elseif (in_array($targetMime, ['image/webp', 'image/png'], true)) {
            imagealphablending($outputImage, false);
            imagesavealpha($outputImage, true);
        }

        ob_start();

        try {
            $encoded = match ($targetMime) {
                'image/webp' => imagewebp($outputImage, null, $quality),
                'image/jpeg' => imagejpeg($outputImage, null, $quality),
                'image/png' => imagepng($outputImage, null, 6),
                default => false,
            };

            $encodedBytes = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            if ($ownsOutputImage) {
                unset($outputImage);
            }

            throw $exception;
        }

        if ($ownsOutputImage) {
            unset($outputImage);
        }

        if (! $encoded || $encodedBytes === '') {
            throw ValidationException::withMessages([
                $errorField => 'Gagal memproses ulang berkas gambar.',
            ]);
        }

        return $encodedBytes;
    }
}
