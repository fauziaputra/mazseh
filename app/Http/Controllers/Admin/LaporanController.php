<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pemeliharaan;
use App\Models\Transaksi;
use App\Services\LaporanService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanController extends Controller
{
    /**
     * Tampilkan laporan keuangan dan operasional lengkap dengan filter rentang tanggal.
     */
    public function index(Request $request, LaporanService $laporanService): View
    {
        $startDate = $this->normalizeDate($request->query('start_date'));
        $endDate = $this->normalizeDate($request->query('end_date'));

        $summary = $laporanService->getFinancialSummary($startDate, $endDate);
        $transactions = $this->transactionsQuery($startDate, $endDate)
            ->paginate(20)
            ->withQueryString();
        $maintenanceRecords = $this->maintenanceQuery($startDate, $endDate)->get();

        return view('admin.laporan.index', compact(
            'summary',
            'transactions',
            'maintenanceRecords',
            'startDate',
            'endDate'
        ));
    }

    /**
     * Unduh laporan transaksi dan keuangan dalam format CSV.
     */
    public function exportCsv(Request $request, LaporanService $laporanService): StreamedResponse
    {
        $startDate = $this->normalizeDate($request->query('start_date'));
        $endDate = $this->normalizeDate($request->query('end_date'));

        return $laporanService->streamCsvReport($startDate, $endDate);
    }

    /**
     * Tampilkan versi cetak (tanpa paginasi) dari laporan keuangan dan operasional.
     */
    public function print(Request $request, LaporanService $laporanService): View
    {
        $startDate = $this->normalizeDate($request->query('start_date'));
        $endDate = $this->normalizeDate($request->query('end_date'));

        $summary = $laporanService->getFinancialSummary($startDate, $endDate);
        $transactions = $this->transactionsQuery($startDate, $endDate)->get();
        $maintenanceRecords = $this->maintenanceQuery($startDate, $endDate)->get();

        return view('admin.laporan.print', compact(
            'summary',
            'transactions',
            'maintenanceRecords',
            'startDate',
            'endDate'
        ));
    }

    /**
     * Bangun query transaksi terfilter berdasarkan rentang tanggal opsional.
     *
     * @return Builder<Transaksi>
     */
    private function transactionsQuery(?string $startDate, ?string $endDate): Builder
    {
        return Transaksi::with(['user', 'mobil', 'pembayaran'])
            ->when($startDate !== null, fn (Builder $query) => $query->whereDate('waktu_pesan', '>=', $startDate))
            ->when($endDate !== null, fn (Builder $query) => $query->whereDate('waktu_pesan', '<=', $endDate))
            ->orderByDesc('id_transaksi');
    }

    /**
     * Bangun query catatan pemeliharaan terfilter berdasarkan rentang tanggal opsional.
     *
     * @return Builder<Pemeliharaan>
     */
    private function maintenanceQuery(?string $startDate, ?string $endDate): Builder
    {
        return Pemeliharaan::with('mobil')
            ->when($startDate !== null, fn (Builder $query) => $query->whereDate('tanggal_masuk', '>=', $startDate))
            ->when($endDate !== null, fn (Builder $query) => $query->whereDate('tanggal_masuk', '<=', $endDate))
            ->orderByDesc('tanggal_masuk');
    }

    /**
     * Normalisasi parameter query tanggal berformat YYYY-MM-DD.
     */
    private function normalizeDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if ($trimmed === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        return $trimmed;
    }
}
