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
        ]);
    }
}
