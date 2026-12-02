<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KategoriMobilRequest;
use App\Models\KategoriMobil;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KategoriMobilController extends Controller
{
    public function __construct(public ActivityLogService $activityLog) {}

    /**
     * Tampilkan seluruh kategori armada beserta jumlah unit di setiap kategori.
     */
    public function index(): View
    {
        $categories = KategoriMobil::withCount('mobil')
            ->orderBy('nama_kategori')
            ->get();

        return view('admin.kategori.index', compact('categories'));
    }

    /**
     * Simpan kategori mobil baru dan catat ke audit log.
     */
    public function store(KategoriMobilRequest $request): RedirectResponse
    {
        $kategori = KategoriMobil::create($request->validated());

        $this->activityLog->log(
            'kategori_mobil',
            'INSERT',
            "Menambahkan kategori mobil {$kategori->nama_kategori}.",
            $request->user()?->id
        );

        return back()->with('success', 'Kategori mobil berhasil ditambahkan.');
    }

    /**
     * Perbarui nama kategori mobil dan catat ke audit log.
     */
    public function update(KategoriMobilRequest $request, int $id): RedirectResponse
    {
        $kategori = KategoriMobil::findOrFail($id);
        $previousName = $kategori->nama_kategori;

        $kategori->update($request->validated());

        $this->activityLog->log(
            'kategori_mobil',
            'UPDATE',
            "Memperbarui kategori mobil {$previousName} menjadi {$kategori->nama_kategori}.",
            $request->user()?->id
        );

        return back()->with('success', 'Kategori mobil berhasil diperbarui.');
    }

    /**
     * Hapus kategori mobil jika tidak lagi digunakan oleh unit armada mana pun.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $kategori = KategoriMobil::withCount('mobil')->findOrFail($id);

        if ($kategori->mobil_count > 0) {
            return back()->with('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh unit armada.');
        }

        $namaKategori = $kategori->nama_kategori;
        $kategori->delete();

        $this->activityLog->log(
            'kategori_mobil',
            'DELETE',
            "Menghapus kategori mobil {$namaKategori}.",
            $request->user()?->id
        );

        return back()->with('success', 'Kategori mobil berhasil dihapus.');
    }
}
