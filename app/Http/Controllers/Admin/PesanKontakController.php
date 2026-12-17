<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PesanKontak;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PesanKontakController extends Controller
{
    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Tampilkan kotak masuk pesan kontak beserta ringkasan status dan filter.
     */
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $topik = (string) $request->query('topik', '');
        $search = trim((string) $request->query('q', ''));

        $query = PesanKontak::with(['user', 'penangan'])->orderByDesc('id_pesan');

        if (in_array($status, PesanKontak::STATUSES, true)) {
            $query->where('status', $status);
        }

        if (in_array($topik, PesanKontak::ALLOWED_TOPICS, true)) {
            $query->where('topik', $topik);
        }

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('nama', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('pesan', 'like', "%{$search}%");
            });
        }

        $stats = [
            'total' => PesanKontak::count(),
            'baru' => PesanKontak::where('status', 'baru')->count(),
            'dibaca' => PesanKontak::where('status', 'dibaca')->count(),
            'selesai' => PesanKontak::where('status', 'selesai')->count(),
        ];

        $messages = $query->paginate(20)->withQueryString();

        return view('admin.pesan-kontak.index', compact('messages', 'stats'));
    }

    /**
     * Perbarui status tindak lanjut dan catatan admin pada pesan kontak.
     */
    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $pesan = PesanKontak::findOrFail($id);

        $validated = $request->validate([
            'status' => ['required', Rule::in(PesanKontak::STATUSES)],
            'catatan_admin' => ['nullable', 'string', 'max:500'],
        ]);

        $catatan = isset($validated['catatan_admin']) ? trim($validated['catatan_admin']) : null;

        $pesan->update([
            'status' => $validated['status'],
            'catatan_admin' => $catatan !== '' ? $catatan : null,
            'ditangani_oleh' => $request->user()->id,
            'ditangani_at' => now(),
        ]);

        $this->activityLog->log(
            'pesan_kontak',
            'UPDATE',
            "Memperbarui status pesan kontak #{$pesan->id_pesan} dari {$pesan->nama} menjadi {$pesan->status}.",
            $request->user()->id,
        );

        return back()->with('success', 'Status pesan kontak berhasil diperbarui.');
    }

    /**
     * Hapus pesan kontak dari kotak masuk admin.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $pesan = PesanKontak::findOrFail($id);
        $idPesan = $pesan->id_pesan;
        $nama = $pesan->nama;

        $pesan->delete();

        $this->activityLog->log(
            'pesan_kontak',
            'DELETE',
            "Menghapus pesan kontak #{$idPesan} dari {$nama}.",
            $request->user()->id,
        );

        return back()->with('success', 'Pesan kontak berhasil dihapus.');
    }
}
