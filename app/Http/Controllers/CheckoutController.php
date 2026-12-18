<?php

namespace App\Http\Controllers;

use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\User;
use App\Notifications\DocumentReuploadRequestedNotification;
use App\Notifications\DocumentVerificationStatusNotification;
use App\Services\DocumentSecurityService;
use App\Services\RentalDateRangeService;
use App\Services\ReverseGeocodingService;
use App\Services\TransaksiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        public TransaksiService $transaksiService,
        public DocumentSecurityService $documentSecurity,
        public ReverseGeocodingService $reverseGeocoding,
        public RentalDateRangeService $rentalDateRange,
    ) {}

    /**
     * Terjemahkan koordinat GPS menjadi alamat teks untuk mengisi titik jemput otomatis.
     */
    public function reverseGeocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $latitude = (float) $validated['latitude'];
        $longitude = (float) $validated['longitude'];
        $resolved = $this->reverseGeocoding->resolveAddress($latitude, $longitude);

        if ($resolved === null) {
            return response()->json([
                'ok' => false,
                'address' => null,
                'latitude' => number_format($latitude, 6, '.', ''),
                'longitude' => number_format($longitude, 6, '.', ''),
                'message' => 'Alamat otomatis tidak ditemukan. Koordinat GPS tetap tersimpan—silakan lengkapi alamat secara manual.',
            ]);
        }

        return response()->json([
            'ok' => true,
            'address' => $resolved['address'],
            'latitude' => number_format($latitude, 6, '.', ''),
            'longitude' => number_format($longitude, 6, '.', ''),
            'source' => $resolved['source'],
        ]);
    }

    /**
     * Tampilkan halaman checkout 3 langkah untuk mobil yang dipilih.
     */
    public function create(string $slug, Request $request): View|RedirectResponse
    {
        $car = KatalogMobil::with('kategori')
            ->where('slug', $slug)
            ->firstOrFail();

        $dateRange = $this->rentalDateRange->resolveQueryRange($request);
        $start = $dateRange['start'];
        $end = $dateRange['end'];

        if (! $dateRange['is_valid']) {
            return redirect()
                ->route('catalog.show', ['slug' => $car->slug, ...$this->rentalDateRange->preservedQueryParams($request)])
                ->with('error', $dateRange['error']);
        }

        if (! $car->isAvailableForDates($start, $end)) {
            return redirect()->route('catalog.show', ['slug' => $car->slug, 'start' => $start, 'end' => $end])
                ->with('error', 'Maaf, unit ini tidak tersedia pada jadwal tanggal yang dipilih.');
        }

        /** @var User $user */
        $user = Auth::user();
        $document = $user->dokumenPelanggan;

        return view('customer.checkout.create', compact('car', 'start', 'end', 'document'));
    }

    /**
     * Simpan transaksi sewa baru, unggahan dokumen KTP & SIM, serta inisiasi pembayaran.
     */
    public function store(Request $request, string $slug): RedirectResponse
    {
        $car = KatalogMobil::where('slug', $slug)->firstOrFail();

        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate([
            'start' => ['required', 'date', 'after_or_equal:today'],
            'end' => ['required', 'date', 'after:start'],
            'waktu_ambil' => ['required', 'string'],
            'opsi_pengemudi' => ['required', 'in:Lepas kunci,Dengan sopir'],
            'metode_pengambilan' => ['required', 'string'],
            'titik_jemput' => ['required', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:30'],
            'sim_number' => ['required', 'string', 'max:50'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'versi' => ['nullable', 'integer', 'min:0'],
            'file_ktp' => ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072'],
            'file_sim' => ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072'],
        ], [
            'start.required' => RentalDateRangeService::ERROR_START_REQUIRED,
            'start.date' => RentalDateRangeService::ERROR_START_INVALID,
            'start.after_or_equal' => RentalDateRangeService::ERROR_START_PAST,
            'end.required' => RentalDateRangeService::ERROR_END_REQUIRED,
            'end.date' => RentalDateRangeService::ERROR_END_INVALID,
            'end.after' => RentalDateRangeService::ERROR_END_NOT_AFTER_START,
        ]);

        if (! $car->isAvailableForDates($validated['start'], $validated['end'])) {
            return redirect()->route('catalog.show', [
                'slug' => $car->slug,
                'start' => $validated['start'],
                'end' => $validated['end'],
            ]);
        }

        $user->update([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'sim_number' => $validated['sim_number'],
            'address' => $validated['titik_jemput'],
        ]);

        $uploadedKtp = $request->hasFile('file_ktp');
        $uploadedSim = $request->hasFile('file_sim');

        if ($uploadedKtp || $uploadedSim) {
            $doc = DocumentPelanggan::firstOrNew(['user_id' => $user->id]);

            if ($uploadedKtp) {
                $doc->file_ktp = $this->documentSecurity->storeEncryptedDocument($request->file('file_ktp'), $doc->file_ktp);
            }

            if ($uploadedSim) {
                $doc->file_sim = $this->documentSecurity->storeEncryptedDocument($request->file('file_sim'), $doc->file_sim);
            }

            $doc->status_verifikasi = 'menunggu_validasi';
            $doc->catatan_verifikasi = null;
            $doc->files_purged_at = null;
            $doc->verified_at = null;
            $doc->verified_by = null;
            $doc->save();

            $user->unreadNotifications()
                ->whereIn('type', [
                    DocumentReuploadRequestedNotification::class,
                    DocumentVerificationStatusNotification::class,
                ])
                ->update(['read_at' => now()]);
        }

        $transaksi = $this->transaksiService->createBooking($user, $car, $validated);

        return redirect()->route('orders.payment', $transaksi->id_transaksi)
            ->with('success', 'Pesanan '.$transaksi->kode_booking.' berhasil dibuat! Silakan selesaikan pembayaran.');
    }
}
