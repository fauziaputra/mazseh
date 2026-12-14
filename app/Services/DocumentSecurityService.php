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
use Throwable;

class DocumentSecurityService
{
    /**
     * Penanda versi format file terenkripsi AES-256 pada disk privat.
     */
    public const ENCRYPTION_PREFIX = 'MAZSEH_ENC_V1:';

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

    /**
     * Validasi gambar, hapus metadata EXIF via GD, enkripsi AES-256, simpan ke disk privat, lalu bersihkan file lama.
     *
     * @throws ValidationException
     */
    public function storeEncryptedDocument(UploadedFile $file, ?string $oldPath = null): string
    {
        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'file' => 'Berkas dokumen tidak dapat dibaca.',
            ]);
        }

        $rawBytes = file_get_contents($realPath);

        if ($rawBytes === false || $rawBytes === '') {
            throw ValidationException::withMessages([
                'file' => 'Berkas dokumen kosong atau rusak.',
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->buffer($rawBytes);

        if (! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                'file' => 'Format dokumen harus JPG, PNG, atau WebP yang valid.',
            ]);
        }

        $cleanBytes = $this->stripExifAndReencode($rawBytes, $detectedMime);

        $jsonPayload = json_encode([
            'mime' => $detectedMime,
            'content' => base64_encode($cleanBytes),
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
     * Re-encode gambar melalui PHP GD agar seluruh metadata EXIF (GPS, perangkat, komentar) terhapus total.
     *
     * @throws ValidationException
     */
    private function stripExifAndReencode(string $rawBytes, string $mime): string
    {
        $image = @imagecreatefromstring($rawBytes);

        if ($image === false) {
            throw ValidationException::withMessages([
                'file' => 'Berkas gambar tidak valid atau rusak.',
            ]);
        }

        if (in_array($mime, ['image/png', 'image/webp'], true)) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        ob_start();

        try {
            $encoded = match ($mime) {
                'image/jpeg' => imagejpeg($image, null, 88),
                'image/png' => imagepng($image, null, 6),
                'image/webp' => imagewebp($image, null, 88),
                default => false,
            };

            $cleanBytes = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }

        unset($image);

        if (! $encoded || $cleanBytes === '') {
            throw ValidationException::withMessages([
                'file' => 'Gagal memproses ulang gambar dokumen.',
            ]);
        }

        return $cleanBytes;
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
