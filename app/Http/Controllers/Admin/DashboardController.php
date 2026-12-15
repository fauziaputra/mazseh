<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DocumentPelanggan;
use App\Models\KatalogMobil;
use App\Models\LogActivity;
use App\Models\Pembayaran;
use App\Models\Transaksi;
use App\Models\User;
use App\Services\LaporanService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Tampilkan dashboard eksekutif admin: ringkasan finansial, status armada, antrean pending, transaksi, dan audit log.
     */
    public function index(LaporanService $laporanService): View
    {
        $financial = $laporanService->getFinancialSummary();

        $fleetStats = [
            'total' => KatalogMobil::count(),
            'tersedia' => KatalogMobil::where('status_ketersediaan', 'tersedia')->count(),
            'disewakan' => KatalogMobil::where('status_ketersediaan', 'disewakan')->count(),
            'maintenance' => KatalogMobil::where('status_ketersediaan', 'maintenance')->count(),
        ];

        $pendingQueues = [
            'pembayaran_pending' => Pembayaran::where('status_pembayaran', 'pending')->count(),
            'dokumen_pending' => DocumentPelanggan::where('status_verifikasi', 'menunggu_validasi')->count(),
            'refund_pending' => Pembayaran::where('status_refund', 'menunggu_proses')->count(),
        ];

        $recentTransactions = Transaksi::with(['user', 'mobil', 'pembayaran'])
            ->orderByDesc('id_transaksi')
            ->limit(5)
            ->get();

        $recentLogs = LogActivity::with('user')
            ->orderByDesc('id_log')
            ->limit(8)
            ->get();

        $monthStart = now()->startOfMonth();
        $monthlyRevenue = (float) Pembayaran::where('status_pembayaran', 'lunas')
            ->whereRaw('COALESCE(waktu_verifikasi, waktu_bayar) >= ?', [$monthStart])
            ->sum('jumlah_bayar');

        $fleetByStatus = collect([
            'tersedia' => $fleetStats['tersedia'],
            'disewakan' => $fleetStats['disewakan'],
            'maintenance' => $fleetStats['maintenance'],
        ]);

        return view('admin.dashboard', [
            'financial' => $financial,
            'fleetStats' => $fleetStats,
            'pendingQueues' => $pendingQueues,
            'recentTransactions' => $recentTransactions,
            'recentLogs' => $recentLogs,
            'monthlyRevenue' => $monthlyRevenue,
            'activeOrders' => Transaksi::whereIn('status_pesanan', ['dikonfirmasi', 'sedang_disewa'])
                ->whereDate('tanggal_selesai', '>=', today())
                ->count(),
            'awaitingPayments' => Pembayaran::awaitingVerification()->count(),
            'customerCount' => User::where('role', 'pelanggan')->count(),
            'pendingDocuments' => $pendingQueues['dokumen_pending'],
            'fleetByStatus' => $fleetByStatus,
            'fleetTotal' => $fleetStats['total'],
            'recentOrders' => $recentTransactions,
            'revenueTrend' => $this->revenueTrend(CarbonImmutable::today()),
            'orderStatusDistribution' => $this->orderStatusDistribution(),
            'topCars' => $this->topCars(),
        ]);
    }

    /**
     * Pendapatan (pembayaran lunas) per hari selama 30 hari terakhir; tampilan memilih rentang 7/14/30 hari.
     *
     * @return Collection<int, array{date: string, label: string, day: string, total: float, count: int, is_today: bool}>
     */
    private function revenueTrend(CarbonImmutable $today): Collection
    {
        $start = $today->subDays(29);

        $rows = Pembayaran::where('status_pembayaran', 'lunas')
            ->whereRaw('DATE(COALESCE(waktu_verifikasi, waktu_bayar)) >= ?', [$start->toDateString()])
            ->selectRaw('DATE(COALESCE(waktu_verifikasi, waktu_bayar)) as tanggal, SUM(jumlah_bayar) as total, COUNT(*) as jumlah')
            ->groupBy('tanggal')
            ->get()
            ->keyBy('tanggal');

        return collect(range(0, 29))->map(function (int $offset) use ($start, $today, $rows): array {
            $day = $start->addDays($offset);
            $row = $rows->get($day->toDateString());

            return [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('D, d M'),
                'day' => $day->format('d'),
                'total' => (float) ($row->total ?? 0),
                'count' => (int) ($row->jumlah ?? 0),
                'is_today' => $day->isSameDay($today),
            ];
        });
    }

    /**
     * Jumlah pesanan per status untuk seluruh transaksi.
     *
     * @return Collection<string, array{label: string, count: int, badge: string}>
     */
    private function orderStatusDistribution(): Collection
    {
        $counts = Transaksi::selectRaw('status_pesanan, COUNT(*) as total')
            ->groupBy('status_pesanan')
            ->pluck('total', 'status_pesanan');

        return collect([
            'menunggu_pembayaran' => ['Menunggu Pembayaran', 'amber'],
            'dikonfirmasi' => ['Dikonfirmasi', 'purple'],
            'sedang_disewa' => ['Sedang Disewa', 'blue'],
            'selesai' => ['Selesai', 'green'],
            'dibatalkan' => ['Dibatalkan', 'red'],
        ])->map(fn (array $meta, string $status): array => [
            'label' => $meta[0],
            'count' => (int) ($counts[$status] ?? 0),
            'badge' => $meta[1],
        ]);
    }

    /**
     * Lima unit paling sering disewa (pesanan yang tidak dibatalkan).
     *
     * @return Collection<int, array{id_mobil: int, nama: string, plat_nomor: string, total_sewa: int, omzet: float}>
     */
    private function topCars(): Collection
    {
        return Transaksi::with('mobil')
            ->where('status_pesanan', '!=', 'dibatalkan')
            ->selectRaw('id_mobil, COUNT(*) as total_sewa, SUM(total_harga) as omzet')
            ->groupBy('id_mobil')
            ->orderByDesc('total_sewa')
            ->orderByDesc('omzet')
            ->limit(5)
            ->get()
            ->map(fn (Transaksi $row): array => [
                'id_mobil' => (int) $row->id_mobil,
                'nama' => $row->mobil->merk_model ?? 'Unit #'.$row->id_mobil,
                'plat_nomor' => $row->mobil->plat_nomor ?? '-',
                'total_sewa' => (int) $row->total_sewa,
                'omzet' => (float) $row->omzet,
            ]);
    }
}
