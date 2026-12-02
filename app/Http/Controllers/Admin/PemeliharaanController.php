<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CompletePemeliharaanRequest;
use App\Http\Requests\Admin\StorePemeliharaanRequest;
use App\Models\KatalogMobil;
use App\Models\Pemeliharaan;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\PemeliharaanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PemeliharaanController extends Controller
{
    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Tampilkan riwayat dan antrean pemeliharaan armada (aktif diprioritaskan di atas).
     */
    public function index(Request $request): View
    {
        $idMobil = $request->query('id_mobil');
        $status = (string) $request->query('status', '');

        $query = Pemeliharaan::with('mobil')
            ->orderByRaw('CASE WHEN tanggal_selesai IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('tanggal_masuk');

        if ($idMobil !== null && $idMobil !== '' && is_numeric($idMobil)) {
            $query->where('id_mobil', (int) $idMobil);
        }

        if ($status === 'aktif') {
            $query->whereNull('tanggal_selesai');
        } elseif ($status === 'selesai') {
            $query->whereNotNull('tanggal_selesai');
        }

        $pemeliharaanList = $query->paginate(15)->withQueryString();
        $cars = KatalogMobil::orderBy('merk_model')->get();

        return view('admin.pemeliharaan.index', compact('pemeliharaanList', 'cars'));
    }

    /**
     * Catat jadwal pemeliharaan armada baru melalui PemeliharaanService.
     */
    public function store(StorePemeliharaanRequest $request, PemeliharaanService $service): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $service->createMaintenance($request->validated(), $actor);

        return back()->with('success', 'Jadwal pemeliharaan armada berhasil dicatat.');
    }

    /**
     * Tandai pemeliharaan armada selesai dan sinkronkan status mobil kembali tersedia.
     */
    public function complete(CompletePemeliharaanRequest $request, int $id, PemeliharaanService $service): RedirectResponse
    {
        $pemeliharaan = Pemeliharaan::with('mobil')->findOrFail($id);
        $validated = $request->validated();

        /** @var User $actor */
        $actor = $request->user();

        $totalBiaya = array_key_exists('total_biaya', $validated) && $validated['total_biaya'] !== null && $validated['total_biaya'] !== ''
            ? (float) $validated['total_biaya']
            : null;

        $service->completeMaintenance(
            $pemeliharaan,
            $validated['tanggal_selesai'],
            $totalBiaya,
            $validated['keterangan_bengkel'] ?? null,
            $actor
        );

        return back()->with('success', 'Pemeliharaan armada telah ditandai selesai dan status mobil kembali tersedia.');
    }

    /**
     * Hapus catatan pemeliharaan dan pulihkan status mobil jika tidak ada servis aktif tersisa.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $pemeliharaan = Pemeliharaan::with('mobil')->findOrFail($id);
        $mobil = $pemeliharaan->mobil;
        $jenisPerawatan = $pemeliharaan->jenis_perawatan;

        $pemeliharaan->delete();

        if ($mobil && $mobil->status_ketersediaan === 'maintenance') {
            $hasActiveMaintenance = Pemeliharaan::where('id_mobil', $mobil->id_mobil)
                ->whereNull('tanggal_selesai')
                ->exists();

            if (! $hasActiveMaintenance) {
                $mobil->update([
                    'status_ketersediaan' => 'tersedia',
                    'versi' => $mobil->versi + 1,
                ]);
            }
        }

        $mobilLabel = $mobil ? "{$mobil->merk_model} ({$mobil->plat_nomor})" : "#{$pemeliharaan->id_mobil}";

        $this->activityLog->log(
            'pemeliharaan',
            'DELETE',
            "Menghapus catatan pemeliharaan {$jenisPerawatan} untuk unit {$mobilLabel}.",
            $request->user()?->id
        );

        return back()->with('success', 'Data pemeliharaan berhasil dihapus.');
    }
}
