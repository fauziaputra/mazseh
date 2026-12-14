<?php

namespace App\Http\Controllers;

use App\Models\DocumentPelanggan;
use App\Models\Pembayaran;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\DocumentSecurityService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class SecureFileController extends Controller
{
    public function __construct(
        public DocumentSecurityService $documentSecurity,
        public ActivityLogService $activityLog,
    ) {}

    /**
     * Tampilkan foto KTP/SIM hanya untuk pemiliknya atau staf (kasir/admin) dengan dekripsi on-the-fly dan audit log staf.
     */
    public function document(Request $request, int $userId, string $type): Response
    {
        abort_unless(in_array($type, ['ktp', 'sim'], true), 404);

        /** @var User $actor */
        $actor = $request->user();
        $this->authorizeOwnerOrStaff($actor, $userId);

        $document = DocumentPelanggan::with('user')->where('user_id', $userId)->firstOrFail();
        $path = $type === 'ktp' ? $document->file_ktp : $document->file_sim;

        abort_if(blank($path), 404);

        $file = $this->documentSecurity->readDocument($path);

        if ($actor->id !== $userId) {
            $docLabel = strtoupper($type);
            $this->activityLog->log(
                'document_pelanggan',
                'VIEW_DOCUMENT',
                "Staf {$actor->email} membuka foto {$docLabel} milik {$document->user?->email}.",
                $actor->id,
                $request->ip()
            );
        }

        return response($file['bytes'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Tampilkan bukti pembayaran hanya untuk pemilik pesanan atau staf.
     */
    public function paymentProof(Request $request, int $paymentId): Response
    {
        $payment = Pembayaran::with('transaksi')->findOrFail($paymentId);

        $this->authorizeOwnerOrStaff($request->user(), (int) $payment->transaksi?->user_id);

        return $this->streamPrivateFile($payment->bukti_bayar);
    }

    /**
     * Tolak akses bila pengguna bukan pemilik data dan bukan staf.
     */
    private function authorizeOwnerOrStaff(User $user, int $ownerId): void
    {
        abort_unless($user->id === $ownerId || $user->canAccessKasirPanel(), 403);
    }

    /**
     * Kirim berkas dari disk privat tanpa cache. Path lama (/storage/...) dibaca dari disk publik.
     */
    private function streamPrivateFile(?string $path): Response
    {
        abort_if(blank($path), 404);

        [$disk, $relativePath] = str_starts_with($path, '/storage/')
            ? ['public', substr($path, strlen('/storage/'))]
            : ['local', $path];

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk($disk);

        abort_unless($storage->exists($relativePath), 404);

        return $storage->response($relativePath, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
