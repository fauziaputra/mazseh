<?php

namespace App\Http\Controllers;

use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\PaymentProofService;
use App\Services\TransaksiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        public TransaksiService $transaksiService,
        public PaymentProofService $paymentProofService,
    ) {}

    /**
     * Tampilkan daftar pesanan milik pelanggan.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();

        $this->transaksiService->expireOverdueOrdersForUser($user->id);
        $this->transaksiService->sendPaymentRemindersForUser($user->id);

        $query = Transaksi::with(['mobil', 'pembayaran'])
            ->where('user_id', $user->id)
            ->orderBy('id_transaksi', 'desc');

        if ($status = $request->query('status')) {
            if ($status !== 'Semua') {
                $query->where('status_pesanan', $status);
            }
        }

        $orders = $query->get();

        return view('customer.orders.index', compact('orders'));
    }

    /**
     * Tampilkan detail pesanan lengkap beserta riwayat timeline.
     */
    public function show(int $id): View|RedirectResponse
    {
        $user = Auth::user();
        $order = Transaksi::with(['mobil', 'pembayaran', 'user'])
            ->where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        $this->transaksiService->expireOrderIfOverdue($order);

        return view('customer.orders.show', compact('order'));
    }

    /**
     * Tampilkan halaman instruksi dan konfirmasi pembayaran.
     */
    public function payment(int $id): View|RedirectResponse
    {
        $user = Auth::user();
        $transaksi = Transaksi::with(['mobil', 'pembayaran', 'user'])
            ->where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        $this->transaksiService->expireOrderIfOverdue($transaksi);

        $rawKasirNumber = config('services.whatsapp.kasir_number')
            ?: config('services.whatsapp.admin_number', '6285785180423');
        $kasirNumber = preg_replace('/[^0-9]/', '', (string) $rawKasirNumber) ?: '6285785180423';

        $startLabel = $transaksi->tanggal_mulai?->translatedFormat('d M Y') ?? '-';
        $endLabel = $transaksi->tanggal_selesai?->translatedFormat('d M Y') ?? '-';
        $waText = implode("\n", [
            'Halo Kasir MAZSEH, saya ingin meminta QRIS resmi untuk pembayaran pesanan sewa mobil:',
            "- Kode Booking: {$transaksi->kode_booking}",
            '- Nama Penyewa: '.($transaksi->user->name ?? '-'),
            '- Unit Mobil: '.($transaksi->mobil->merk_model ?? '-'),
            "- Jadwal Sewa: {$startLabel} s/d {$endLabel} ({$transaksi->duration_days} hari)",
            "- Total Tagihan: {$transaksi->formatted_total}",
            'Mohon kirimkan kode QRIS resminya. Terima kasih.',
        ]);
        $kasirQrisWaUrl = 'https://wa.me/'.$kasirNumber.'?text='.rawurlencode($waText);

        $bankInfo = [
            'name' => (string) config('mazseh.bank_name', 'BCA'),
            'account_number' => (string) config('mazseh.bank_account_number', '800-992-1234'),
            'account_number_raw' => preg_replace('/[^0-9]/', '', (string) config('mazseh.bank_account_number', '800-992-1234')) ?: '8009921234',
            'account_holder' => (string) config('mazseh.bank_account_holder', 'PT MAZSEH RENTAL NUSANTARA'),
            'kasir_hours' => (string) config('mazseh.kasir_hours', '07.00 – 22.00 WIB'),
        ];

        return view('customer.orders.payment', compact('transaksi', 'kasirQrisWaUrl', 'bankInfo'));
    }

    /**
     * Simpan konfirmasi pembayaran dari pelanggan.
     */
    public function submitPayment(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        $transaksi = Transaksi::with(['mobil', 'pembayaran'])
            ->where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        if ($this->transaksiService->expireOrderIfOverdue($transaksi)) {
            return redirect()->route('orders.show', $transaksi->id_transaksi)
                ->with('error', 'Batas waktu pembayaran telah berakhir sehingga pesanan dibatalkan otomatis. Silakan buat pesanan baru.');
        }

        if ($transaksi->status_pesanan !== 'menunggu_pembayaran') {
            return redirect()->route('orders.show', $transaksi->id_transaksi)
                ->with('error', 'Pesanan ini tidak lagi menunggu pembayaran.');
        }

        if ($transaksi->pembayaran?->isAwaitingVerification()) {
            return redirect()->route('orders.payment', $transaksi->id_transaksi)
                ->with('error', 'Konfirmasi pembayaran Anda sedang diverifikasi kasir.');
        }

        $validated = $request->validate([
            'metode_pembayaran' => ['required', Rule::in(Pembayaran::PAYMENT_METHODS)],
            'referensi_pembayaran' => ['nullable', 'string', 'max:100'],
            'bukti_bayar' => ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:3072'],
        ]);

        $buktiPath = null;
        if ($request->hasFile('bukti_bayar')) {
            $buktiPath = $this->paymentProofService->storeAsWebp(
                $request->file('bukti_bayar'),
                $transaksi->pembayaran?->bukti_bayar,
            );
        }

        $pembayaran = $transaksi->pembayaran ?? new Pembayaran(['id_transaksi' => $transaksi->id_transaksi]);
        $pembayaran->metode_pembayaran = $validated['metode_pembayaran'];
        $pembayaran->referensi_pembayaran = $validated['referensi_pembayaran'] ?? 'PAY-'.strtoupper(bin2hex(random_bytes(4)));
        if ($buktiPath) {
            $pembayaran->bukti_bayar = $buktiPath;
        }
        $pembayaran->jumlah_bayar = $transaksi->total_harga;
        $pembayaran->status_pembayaran = 'pending';
        $pembayaran->waktu_bayar = now();
        $pembayaran->kasir_id = null;
        $pembayaran->waktu_verifikasi = null;
        $pembayaran->catatan_kasir = null;
        $pembayaran->save();

        $this->transaksiService->markPaymentActionNotificationsAsRead($user, (int) $transaksi->id_transaksi);

        return redirect()->route('orders.confirmed', $transaksi->id_transaksi)
            ->with('success', 'Konfirmasi pembayaran terkirim. Kasir MAZSEH akan memverifikasinya segera.');
    }

    /**
     * Tampilkan halaman sukses konfirmasi pesanan.
     */
    public function confirmed(int $id): View|RedirectResponse
    {
        $user = Auth::user();
        $transaksi = Transaksi::with(['mobil', 'pembayaran', 'user'])
            ->where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        return view('customer.orders.confirmed', compact('transaksi'));
    }

    /**
     * Tampilkan bukti sewa resmi (invoice) siap cetak.
     */
    public function receipt(int $id): View|RedirectResponse
    {
        $user = Auth::user();
        $order = Transaksi::with(['mobil', 'pembayaran', 'user'])
            ->where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        if (! $order->pembayaran?->isPaid()) {
            return redirect()->route('orders.show', $order->id_transaksi)
                ->with('error', 'Kuitansi tersedia setelah pembayaran diverifikasi kasir.');
        }

        return view('customer.orders.receipt', compact('order'));
    }

    /**
     * Batalkan pesanan sewa jika belum dibayar/diserahterimakan.
     */
    public function cancel(Request $request, int $id): RedirectResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $order = Transaksi::where('user_id', $user->id)
            ->where('id_transaksi', $id)
            ->firstOrFail();

        if ($order->status_pesanan === 'dibatalkan') {
            return back()->with('error', 'Pesanan ini sudah dibatalkan sebelumnya.');
        }

        if ($order->status_pesanan === 'selesai') {
            return back()->with('error', 'Pesanan yang sudah selesai tidak dapat dibatalkan.');
        }

        $validated = $request->validate([
            'alasan_batal' => ['required', 'string', 'max:500'],
        ]);

        $this->transaksiService->cancelOrder($order, $validated['alasan_batal'], $user);

        return redirect()->route('orders.show', $order->id_transaksi)
            ->with('success', 'Pesanan '.$order->kode_booking.' telah berhasil dibatalkan.');
    }
}
