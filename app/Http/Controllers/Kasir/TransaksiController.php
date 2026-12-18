<?php

namespace App\Http\Controllers\Kasir;

use App\Http\Controllers\Controller;
use App\Http\Requests\Kasir\RescheduleTransaksiRequest;
use App\Http\Requests\Kasir\WalkInTransaksiRequest;
use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\DocumentSecurityService;
use App\Services\TransaksiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class TransaksiController extends Controller
{
    public const MIN_CUSTOMER_SEARCH_LENGTH = 2;

    public const MAX_CUSTOMER_SEARCH_RESULTS = 12;

    public function __construct(
        public TransaksiService $transaksiService,
        public ActivityLogService $activityLog,
        public DocumentSecurityService $documentSecurity,
    ) {}

    /**
     * Tampilkan daftar seluruh transaksi sewa dengan filter status dan pencarian.
     */
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $query = Transaksi::with(['user', 'mobil', 'pembayaran'])
            ->orderByDesc('id_transaksi');

        if (in_array($status, ['menunggu_pembayaran', 'dikonfirmasi', 'sedang_disewa', 'selesai', 'dibatalkan'], true)) {
            $query->where('status_pesanan', $status);
        }

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('kode_booking', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $user) use ($search): void {
                        $user->where('name', 'like', "%{$search}%");
                    })
                    ->orWhereHas('mobil', function (Builder $mobil) use ($search): void {
                        $mobil->where('plat_nomor', 'like', "%{$search}%")
                            ->orWhere('merk_model', 'like', "%{$search}%");
                    });
            });
        }

        $transaksiList = $query->paginate(15)->withQueryString();

        return view('kasir.transaksi.index', compact('transaksiList'));
    }

    /**
     * Tampilkan formulir pembuatan transaksi walk-in di loket kasir.
     */
    public function create(Request $request): View
    {
        $cars = KatalogMobil::with('kategori')
            ->where('status_ketersediaan', 'tersedia')
            ->orderBy('merk_model')
            ->get();

        $selectedCustomer = null;
        $oldUserId = $request->old('user_id');

        if (is_numeric($oldUserId)) {
            $customer = $this->activeCustomersQuery()->find((int) $oldUserId);

            if ($customer !== null) {
                $selectedCustomer = $this->formatCustomerOption($customer);
            }
        }

        return view('kasir.transaksi.create', compact('cars', 'selectedCustomer'));
    }

    /**
     * Cari pelanggan aktif secara ringan (JSON) untuk autocomplete transaksi walk-in.
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $search = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($search) < self::MIN_CUSTOMER_SEARCH_LENGTH) {
            return response()->json([
                'data' => [],
                'min_length' => self::MIN_CUSTOMER_SEARCH_LENGTH,
            ]);
        }

        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $pattern = "%{$escaped}%";

        $customers = $this->activeCustomersQuery()
            ->where(function (Builder $inner) use ($pattern): void {
                $inner->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("phone LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("sim_number LIKE ? ESCAPE '!'", [$pattern]);
            })
            ->orderBy('name')
            ->limit(self::MAX_CUSTOMER_SEARCH_RESULTS)
            ->get();

        return response()->json([
            'data' => $customers->map(fn (User $customer): array => $this->formatCustomerOption($customer))->all(),
            'min_length' => self::MIN_CUSTOMER_SEARCH_LENGTH,
        ]);
    }

    /**
     * Simpan transaksi walk-in baru beserta pembuatan pelanggan otomatis dan dokumen KTP/SIM opsional.
     */
    public function store(WalkInTransaksiRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        /** @var User $kasir */
        $kasir = $request->user();

        /** @var array{name: string, email: string, password: string}|null $walkInCredentials */
        $walkInCredentials = null;

        /** @var list<string> $storedPaths */
        $storedPaths = [];
        /** @var list<string> $oldPathsToDelete */
        $oldPathsToDelete = [];
        $ktpPath = null;
        $simPath = null;

        try {
            if ($request->hasFile('file_ktp')) {
                $ktpPath = $this->documentSecurity->storeEncryptedDocument($request->file('file_ktp'));
                $storedPaths[] = $ktpPath;
            }

            if ($request->hasFile('file_sim')) {
                $simPath = $this->documentSecurity->storeEncryptedDocument($request->file('file_sim'));
                $storedPaths[] = $simPath;
            }

            $transaksi = DB::transaction(function () use ($validated, $kasir, $ktpPath, $simPath, &$walkInCredentials, &$oldPathsToDelete): Transaksi {
                if (! empty($validated['user_id'])) {
                    $customer = User::findOrFail((int) $validated['user_id']);
                } else {
                    $temporaryPassword = Str::random(12);

                    $customer = User::firstOrCreate(
                        ['email' => strtolower((string) $validated['customer_email'])],
                        [
                            'name' => $validated['customer_name'],
                            'phone' => $validated['customer_phone'],
                            'sim_number' => $validated['sim_number'],
                            'password' => Hash::make($temporaryPassword),
                        ]
                    );

                    if ($customer->wasRecentlyCreated) {
                        $customer->forceFill(['role' => 'pelanggan'])->save();
                        $walkInCredentials = [
                            'name' => $customer->name,
                            'email' => $customer->email,
                            'password' => $temporaryPassword,
                        ];
                    }
                }

                if (empty($customer->sim_number) && ! empty($validated['sim_number'])) {
                    $customer->update(['sim_number' => $validated['sim_number']]);
                }

                if ($ktpPath !== null || $simPath !== null) {
                    $document = DocumentPelanggan::firstOrNew(['user_id' => $customer->id]);

                    if ($ktpPath !== null) {
                        if (filled($document->file_ktp) && $document->file_ktp !== $ktpPath) {
                            $oldPathsToDelete[] = (string) $document->file_ktp;
                        }

                        $document->file_ktp = $ktpPath;
                    }

                    if ($simPath !== null) {
                        if (filled($document->file_sim) && $document->file_sim !== $simPath) {
                            $oldPathsToDelete[] = (string) $document->file_sim;
                        }

                        $document->file_sim = $simPath;
                    }

                    $hasBothFiles = filled($document->file_ktp) && filled($document->file_sim);
                    $autoVerify = ! empty($validated['verifikasi_dokumen']);

                    $document->files_purged_at = null;

                    if ($hasBothFiles && $autoVerify) {
                        $document->status_verifikasi = 'disetujui';
                        $document->catatan_verifikasi = 'Diverifikasi langsung oleh kasir saat transaksi walk-in.';
                        $document->verified_at = now();
                        $document->verified_by = $kasir->id;
                    } elseif ($hasBothFiles) {
                        $document->status_verifikasi = 'menunggu_validasi';
                        $document->verified_at = null;
                        $document->verified_by = null;
                    } elseif (! $document->exists) {
                        $document->status_verifikasi = 'belum_upload';
                        $document->verified_at = null;
                        $document->verified_by = null;
                    }

                    $document->save();

                    $this->activityLog->log(
                        'document_pelanggan',
                        'UPDATE',
                        "Unggah dokumen pelanggan walk-in {$customer->name}: {$document->status_verifikasi}",
                        $kasir->id
                    );
                }

                $car = KatalogMobil::findOrFail((int) $validated['id_mobil']);

                return $this->transaksiService->createBooking($customer, $car, $validated, $kasir->id);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                $this->documentSecurity->deleteStoredFile($path);
            }

            throw $exception;
        }

        foreach ($oldPathsToDelete as $oldPath) {
            $this->documentSecurity->deleteStoredFile($oldPath);
        }

        $redirect = redirect()
            ->route('kasir.transaksi.show', $transaksi->id_transaksi)
            ->with('success', 'Transaksi walk-in '.$transaksi->kode_booking.' berhasil dibuat.');

        if ($walkInCredentials !== null) {
            $redirect->with('walkin_credentials', $walkInCredentials);
        }

        return $redirect;
    }

    /**
     * Tampilkan detail transaksi untuk operasional kasir.
     */
    public function show(int $id): View
    {
        $order = Transaksi::with(['user.dokumenPelanggan', 'mobil.kategori', 'pembayaran.kasir'])
            ->findOrFail($id);

        return view('kasir.transaksi.show', compact('order'));
    }

    /**
     * Catat serah-terima kunci unit kepada pelanggan.
     */
    public function handover(Request $request, int $id): RedirectResponse
    {
        $order = Transaksi::with(['mobil', 'pembayaran'])->findOrFail($id);

        /** @var User $actor */
        $actor = $request->user();

        $this->transaksiService->handoverUnit($order, $actor);

        return back()->with('success', 'Unit armada berhasil diserahterimakan. Status pesanan kini Sedang Disewa.');
    }

    /**
     * Catat pengembalian unit armada dari pelanggan ke pool.
     */
    public function returnUnit(Request $request, int $id): RedirectResponse
    {
        $order = Transaksi::with('mobil')->findOrFail($id);

        /** @var User $actor */
        $actor = $request->user();

        $this->transaksiService->returnUnit($order, $actor);

        return back()->with('success', 'Pengembalian unit berhasil dicatat. Status pesanan kini Selesai.');
    }

    /**
     * Proses ubah jadwal (reschedule) transaksi dari panel kasir.
     */
    public function reschedule(RescheduleTransaksiRequest $request, int $id): RedirectResponse
    {
        $order = Transaksi::with(['mobil', 'pembayaran'])->findOrFail($id);

        /** @var User $actor */
        $actor = $request->user();

        $result = $this->transaksiService->rescheduleOrder($order, $request->validated(), $actor);

        $message = 'Jadwal pesanan '.$result['transaksi']->kode_booking.' berhasil diperbarui.';

        if ($result['selisih_harga'] > 0) {
            $message .= ' Tambahan pembayaran Rp'.number_format($result['selisih_harga'], 0, ',', '.').' telah dicatat.';
        } elseif ($result['perlu_refund']) {
            $message .= ' Selisih kelebihan bayar Rp'.number_format(abs($result['selisih_harga']), 0, ',', '.').' otomatis masuk ke antrean Refund.';
        }

        return redirect()
            ->route('kasir.transaksi.show', $order->id_transaksi)
            ->with('success', $message);
    }

    /**
     * Batalkan pesanan dari panel kasir dengan alasan wajib.
     */
    public function cancel(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate(
            [
                'alasan_batal' => ['required', 'string', 'max:500'],
            ],
            [
                'alasan_batal.required' => 'Alasan pembatalan wajib diisi.',
                'alasan_batal.string' => 'Alasan pembatalan harus berupa teks.',
                'alasan_batal.max' => 'Alasan pembatalan maksimal 500 karakter.',
            ]
        );

        $order = Transaksi::with(['mobil', 'pembayaran'])->findOrFail($id);

        /** @var User $actor */
        $actor = $request->user();

        $this->transaksiService->cancelOrder($order, $validated['alasan_batal'], $actor);

        return back()->with('success', 'Pesanan '.$order->kode_booking.' telah dibatalkan.');
    }

    /**
     * Tampilkan kuitansi transaksi siap cetak.
     */
    public function receipt(int $id): View
    {
        $order = Transaksi::with(['mobil', 'pembayaran.kasir', 'user'])->findOrFail($id);

        return view('customer.orders.receipt', compact('order'));
    }

    /**
     * Query dasar akun pelanggan aktif dengan kolom minimal untuk pencarian walk-in.
     *
     * @return Builder<User>
     */
    private function activeCustomersQuery(): Builder
    {
        return User::query()
            ->select(['id', 'name', 'email', 'phone', 'sim_number'])
            ->with('dokumenPelanggan:id_dokumen,user_id,status_verifikasi')
            ->where('role', 'pelanggan')
            ->whereNull('deactivated_at');
    }

    /**
     * Format ringkasan pelanggan untuk respons autocomplete dan pemulihan input lama.
     *
     * @return array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     phone: ?string,
     *     sim_number: ?string,
     *     doc_status: string,
     *     doc_label: string,
     *     doc_badge_class: string
     * }
     */
    private function formatCustomerOption(User $customer): array
    {
        $doc = $customer->dokumenPelanggan;
        $status = (string) ($doc?->status_verifikasi ?? 'belum_upload');

        $badgeClass = match ($status) {
            'disetujui' => 'green',
            'menunggu_validasi' => 'amber',
            'ditolak' => 'red',
            default => '',
        };

        return [
            'id' => (int) $customer->id,
            'name' => (string) $customer->name,
            'email' => (string) $customer->email,
            'phone' => $customer->phone,
            'sim_number' => $customer->sim_number,
            'doc_status' => $status,
            'doc_label' => (string) ($doc?->status_label ?? 'Belum Upload'),
            'doc_badge_class' => $badgeClass,
        ];
    }
}
