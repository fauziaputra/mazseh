<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kasir\VerifyDokumenRequest;
use App\Models\DocumentPelanggan;
use App\Models\User;
use App\Notifications\DocumentVerificationStatusNotification;
use App\Services\ActivityLogService;
use App\Services\DocumentRetentionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DokumenController extends Controller
{
    public function __construct(
        public ActivityLogService $activityLog,
        public DocumentRetentionService $documentRetention,
    ) {}

    /**
     * Tampilkan daftar dokumen identitas KTP & SIM pelanggan untuk verifikasi.
     */
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $query = DocumentPelanggan::with('user')
            ->orderByRaw("CASE WHEN status_verifikasi = 'menunggu_validasi' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at');

        if (in_array($status, ['menunggu_validasi', 'disetujui', 'ditolak', 'belum_upload'], true)) {
            $query->where('status_verifikasi', $status);
        }

        if ($search !== '') {
            $query->whereHas('user', function (Builder $user) use ($search): void {
                $user->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('sim_number', 'like', "%{$search}%");
            });
        }

        $dokumenList = $query->paginate(15)->withQueryString();

        return view('kasir.dokumen.index', compact('dokumenList'));
    }

    /**
     * Perbarui status verifikasi dokumen KTP & SIM pelanggan dan catat log aktivitas.
     */
    public function verify(VerifyDokumenRequest $request, int $id): RedirectResponse
    {
        $dokumen = DocumentPelanggan::with('user')->findOrFail($id);
        $validated = $request->validated();
        $status = $validated['status_verifikasi'];

        if ($status === 'disetujui' && ! $dokumen->hasStoredFiles() && $dokumen->status_verifikasi !== 'disetujui') {
            return back()->withErrors([
                'status_verifikasi' => 'Dokumen tidak dapat disetujui karena berkas KTP/SIM belum diunggah.',
            ]);
        }

        /** @var User $actor */
        $actor = $request->user();

        $dokumen->update([
            'status_verifikasi' => $status,
            'catatan_verifikasi' => $validated['catatan_verifikasi'] ?? null,
            'verified_at' => $status === 'disetujui' ? now() : null,
            'verified_by' => $status === 'disetujui' ? $actor->id : null,
        ]);

        $this->activityLog->log(
            'document_pelanggan',
            'UPDATE',
            "Verifikasi dokumen pelanggan {$dokumen->user->name}: {$dokumen->status_verifikasi}",
            $actor->id
        );

        if ($dokumen->user) {
            $dokumen->user->notify(new DocumentVerificationStatusNotification(
                $status,
                $validated['catatan_verifikasi'] ?? null
            ));
        }

        return back()->with('success', 'Status verifikasi dokumen '.$dokumen->user->name.' berhasil diperbarui.');
    }

    /**
     * Minta pelanggan mengunggah ulang berkas KTP & SIM dengan catatan alasan wajib.
     */
    public function requestReupload(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(
            [
                'catatan_verifikasi' => ['required', 'string', 'max:500'],
            ],
            [
                'catatan_verifikasi.required' => 'Alasan permintaan unggah ulang dokumen wajib diisi.',
                'catatan_verifikasi.string' => 'Alasan permintaan unggah ulang harus berupa teks.',
                'catatan_verifikasi.max' => 'Alasan permintaan unggah ulang maksimal 500 karakter.',
            ]
        );

        $dokumen = DocumentPelanggan::with('user')->findOrFail($id);

        /** @var User $actor */
        $actor = $request->user();

        $this->documentRetention->requestReupload($dokumen, $actor, $validated['catatan_verifikasi']);

        $redirect = back()->with('success', 'Permintaan unggah ulang dokumen untuk '.$dokumen->user->name.' telah dikirim.');
        $whatsappUrl = $this->documentRetention->buildReuploadWhatsappUrl($dokumen, $validated['catatan_verifikasi']);

        if ($whatsappUrl !== null) {
            $redirect->with('reupload_whatsapp', [
                'name' => $dokumen->user->name,
                'url' => $whatsappUrl,
            ]);
        }

        return $redirect;
    }
}
