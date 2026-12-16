<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreKatalogMobilRequest;
use App\Http\Requests\Admin\UpdateKatalogMobilRequest;
use App\Models\KatalogMobil;
use App\Models\KategoriMobil;
use App\Services\ActivityLogService;
use App\Services\CarImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class KatalogMobilController extends Controller
{
    public function __construct(
        public ActivityLogService $activityLog,
        public CarImageService $carImageService,
    ) {}

    /**
     * Tampilkan daftar armada dengan filter status, kategori, dan pencarian.
     */
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $idKategori = $request->query('id_kategori');
        $search = trim((string) $request->query('q', ''));

        $query = KatalogMobil::with('kategori')->orderByDesc('id_mobil');

        if (in_array($status, ['tersedia', 'disewakan', 'maintenance'], true)) {
            $query->where('status_ketersediaan', $status);
        }

        if ($idKategori !== null && $idKategori !== '' && is_numeric($idKategori)) {
            $query->where('id_kategori', (int) $idKategori);
        }

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('merk_model', 'like', "%{$search}%")
                    ->orWhere('plat_nomor', 'like', "%{$search}%");
            });
        }

        $cars = $query->paginate(15)->withQueryString();
        $categories = KategoriMobil::orderBy('nama_kategori')->get();

        return view('admin.mobil.index', compact('cars', 'categories'));
    }

    /**
     * Tampilkan form tambah unit armada baru.
     */
    public function create(): View
    {
        $categories = KategoriMobil::orderBy('nama_kategori')->get();

        return view('admin.mobil.create', compact('categories'));
    }

    /**
     * Simpan unit armada baru ke katalog dan catat ke audit log.
     */
    public function store(StoreKatalogMobilRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $slug = filled($validated['slug'] ?? null)
            ? Str::slug((string) $validated['slug'])
            : $this->generateUniqueSlug($validated['merk_model'], $validated['plat_nomor']);

        $fotoPath = $request->hasFile('foto_mobil')
            ? $this->carImageService->storeAsWebp($request->file('foto_mobil'))
            : '/assets/avanza.webp';

        $car = KatalogMobil::create([
            'id_kategori' => $validated['id_kategori'],
            'plat_nomor' => $validated['plat_nomor'],
            'merk_model' => $validated['merk_model'],
            'slug' => $slug,
            'tahun' => $validated['tahun'],
            'transmisi' => $validated['transmisi'],
            'jumlah_kursi' => $validated['jumlah_kursi'],
            'bahan_bakar' => $validated['bahan_bakar'],
            'kota' => $validated['kota'],
            'harga_sewa' => $validated['harga_sewa'],
            'status_ketersediaan' => $validated['status_ketersediaan'],
            'label' => $validated['label'] ?? null,
            'deskripsi' => $validated['deskripsi'] ?? null,
            'fitur' => $this->normalizeFitur($validated['fitur'] ?? null),
            'foto_mobil' => $fotoPath,
            'versi' => 0,
        ]);

        $this->activityLog->log(
            'katalog_mobil',
            'INSERT',
            "Menambahkan unit armada {$car->merk_model} ({$car->plat_nomor}).",
            $request->user()?->id
        );

        return redirect()
            ->route('admin.mobil.index')
            ->with('success', 'Unit armada baru berhasil ditambahkan.');
    }

    /**
     * Tampilkan form ubah data unit armada.
     */
    public function edit(int $id): View
    {
        $car = KatalogMobil::findOrFail($id);
        $categories = KategoriMobil::orderBy('nama_kategori')->get();

        return view('admin.mobil.edit', compact('car', 'categories'));
    }

    /**
     * Perbarui data unit armada dengan pengecekan Optimistic Locking (kolom versi).
     */
    public function update(UpdateKatalogMobilRequest $request, int $id): RedirectResponse
    {
        $car = KatalogMobil::findOrFail($id);
        $validated = $request->validated();

        if ((int) $validated['versi'] !== (int) $car->versi) {
            return back()
                ->withInput()
                ->with('error', 'Data mobil ini telah diubah oleh pengguna/transaksi lain. Silakan muat ulang halaman dan coba lagi.');
        }

        $slug = filled($validated['slug'] ?? null)
            ? Str::slug((string) $validated['slug'])
            : ($car->slug ?: $this->generateUniqueSlug($validated['merk_model'], $validated['plat_nomor'], $car->id_mobil));

        $fotoPath = $request->hasFile('foto_mobil')
            ? $this->carImageService->storeAsWebp($request->file('foto_mobil'), $car->foto_mobil)
            : $car->foto_mobil;

        $car->update([
            'id_kategori' => $validated['id_kategori'],
            'plat_nomor' => $validated['plat_nomor'],
            'merk_model' => $validated['merk_model'],
            'slug' => $slug,
            'tahun' => $validated['tahun'],
            'transmisi' => $validated['transmisi'],
            'jumlah_kursi' => $validated['jumlah_kursi'],
            'bahan_bakar' => $validated['bahan_bakar'],
            'kota' => $validated['kota'],
            'harga_sewa' => $validated['harga_sewa'],
            'status_ketersediaan' => $validated['status_ketersediaan'],
            'label' => $validated['label'] ?? null,
            'deskripsi' => $validated['deskripsi'] ?? null,
            'fitur' => $this->normalizeFitur($validated['fitur'] ?? null),
            'foto_mobil' => $fotoPath,
            'versi' => $car->versi + 1,
        ]);

        $this->activityLog->log(
            'katalog_mobil',
            'UPDATE',
            "Memperbarui unit armada {$car->merk_model} ({$car->plat_nomor}) ke versi {$car->versi}.",
            $request->user()?->id
        );

        return redirect()
            ->route('admin.mobil.index')
            ->with('success', 'Data unit armada berhasil diperbarui.');
    }

    /**
     * Hapus unit armada jika tidak memiliki transaksi yang masih aktif.
     */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $car = KatalogMobil::findOrFail($id);

        $hasActiveTransaction = $car->transaksi()
            ->whereIn('status_pesanan', ['menunggu_pembayaran', 'dikonfirmasi', 'sedang_disewa'])
            ->exists();

        if ($hasActiveTransaction) {
            return back()->with('error', 'Unit armada tidak dapat dihapus karena masih memiliki transaksi aktif.');
        }

        $carLabel = "{$car->merk_model} ({$car->plat_nomor})";
        $oldPhotoPath = $car->foto_mobil;
        $car->delete();
        $this->carImageService->deleteManagedPhoto($oldPhotoPath);

        $this->activityLog->log(
            'katalog_mobil',
            'DELETE',
            "Menghapus unit armada {$carLabel}.",
            $request->user()?->id
        );

        return back()->with('success', 'Unit armada berhasil dihapus.');
    }

    /**
     * Konversi input fitur (array atau string dipisah koma) menjadi daftar string bersih.
     *
     * @return list<string>
     */
    private function normalizeFitur(mixed $fitur): array
    {
        if (is_array($fitur)) {
            return array_values(array_filter(array_map(
                static fn (mixed $item): string => trim((string) $item),
                $fitur
            )));
        }

        if (is_string($fitur)) {
            return array_values(array_filter(array_map('trim', explode(',', $fitur))));
        }

        return [];
    }

    /**
     * Hasilkan slug unik dari merk/model dan plat nomor kendaraan.
     */
    private function generateUniqueSlug(string $merkModel, string $platNomor, ?int $ignoreMobilId = null): string
    {
        $base = Str::limit(Str::slug($merkModel.'-'.$platNomor) ?: 'unit', 90, '');
        $slug = $base;
        $counter = 2;

        while (
            KatalogMobil::where('slug', $slug)
                ->when($ignoreMobilId !== null, fn (Builder $query) => $query->where('id_mobil', '!=', $ignoreMobilId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
