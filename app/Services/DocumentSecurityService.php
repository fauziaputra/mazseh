<?php

namespace App\Services;

use finfo;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;

class DocumentSecurityService
{
    /**
     * Penanda versi format file terenkripsi AES-256 pada disk privat.
     */
    public const ENCRYPTION_PREFIX = 'MAZSEH_ENC_V1:';

    /**
     * Batas maksimum lebar/tinggi piksel foto dokumen KTP & SIM agar teks identitas tetap tajam.
     */
    public const MAX_DIMENSION = 1600;

    /**
     * Kualitas kompresi WebP untuk dokumen identitas (0-100).
     */
    public const WEBP_QUALITY = 85;

    /**
     * Daftar tipe MIME gambar yang diizinkan untuk berkas KTP & SIM.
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
     * Validasi gambar, koreksi EXIF, resize proporsional, konversi ke WebP, enkripsi AES-256,
     * simpan ke disk privat, lalu bersihkan file lama.
     *
     * @throws ValidationException
     */
    public function storeEncryptedDocument(UploadedFile $file, ?string $oldPath = null): string
    {
        $optimized = $this->imageOptimizer->optimizeUploadedFile(
            file: $file,
            maxDimension: self::MAX_DIMENSION,
            quality: self::WEBP_QUALITY,
            targetMime: 'image/webp',
            errorField: 'file',
            allowedMimes: self::ALLOWED_MIMES,
        );

        $jsonPayload = json_encode([
            'mime' => $optimized['mime'],
            'content' => base64_encode($optimized['bytes']),
        ], JSON_THROW_ON_ERROR);

        $encryptedPayload = self::ENCRYPTION_PREFIX.Crypt::encryptString($jsonPayload);
        $newPath = 'documents/'.Str::uuid()->toString().'.enc';

        Storage::disk('local')->put($newPath, $encryptedPayload);

        if (filled($oldPath) && $oldPath !== $newPath) {
            $this->deleteStoredFile($oldPath);
        }

        return $newPath;
    }

    /**
     * Baca dan dekripsi berkas dokumen (mendukung backward compatibility untuk berkas lama tanpa enkripsi).
     *
     * @return array{bytes: string, mime: string}
     */
    public function readDocument(string $path): array
    {
        [$disk, $relativePath] = $this->resolveDiskAndPath($path);
        $storage = Storage::disk($disk);

        abort_unless($storage->exists($relativePath), 404);

        $rawContent = (string) $storage->get($relativePath);

        if (str_starts_with($rawContent, self::ENCRYPTION_PREFIX)) {
            $cipherText = substr($rawContent, strlen(self::ENCRYPTION_PREFIX));

            try {
                $json = Crypt::decryptString($cipherText);
                /** @var array{mime?: mixed, content?: mixed} $decoded */
                $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            } catch (DecryptException|JsonException) {
                abort(500, 'Gagal mendekripsi berkas dokumen.');
            }

            $bytes = base64_decode((string) ($decoded['content'] ?? ''), true);
            $mime = (string) ($decoded['mime'] ?? '');

            if ($bytes === false || $mime === '') {
                abort(500, 'Gagal mendekripsi berkas dokumen.');
            }

            return [
                'bytes' => $bytes,
                'mime' => $mime,
            ];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($rawContent);
        $mime = is_string($detectedMime) && $detectedMime !== '' ? $detectedMime : 'application/octet-stream';

        return [
            'bytes' => $rawContent,
            'mime' => $mime,
        ];
    }

    /**
     * Hapus berkas dokumen lama atau kedaluwarsa dari disk penyimpanan yang sesuai.
     */
    public function deleteStoredFile(?string $path): void
    {
        if (blank($path)) {
            return;
        }

        [$disk, $relativePath] = $this->resolveDiskAndPath($path);
        $storage = Storage::disk($disk);

        if ($storage->exists($relativePath)) {
            $storage->delete($relativePath);
        }
    }

    /**
     * Petakan path tersimpan ke nama disk (`public` untuk path lama `/storage/...`, selain itu `local`).
     *
     * @return array{0: string, 1: string}
     */
    private function resolveDiskAndPath(string $path): array
    {
        if (str_starts_with($path, '/storage/')) {
            return ['public', substr($path, strlen('/storage/'))];
        }

        return ['local', $path];
    }
}
