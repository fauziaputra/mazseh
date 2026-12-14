<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LogActivityController extends Controller
{
    /**
     * Daftar jenis aksi audit yang valid.
     *
     * @var list<string>
     */
    public const ACTION_TYPES = [
        'INSERT',
        'UPDATE',
        'DELETE',
        'LOGIN_FAILED',
        'SQLI_ATTEMPT',
        'VIEW_DOCUMENT',
        'SYSTEM_MAINTENANCE',
    ];

    /**
     * Daftar tabel terdampak yang valid untuk filter audit log.
     *
     * @var list<string>
     */
    public const TABLES = [
        'users',
        'katalog_mobil',
        'kategori_mobil',
        'transaksi',
        'pembayaran',
        'pemeliharaan',
        'document_pelanggan',
    ];

    /**
     * Tampilkan catatan audit aktivitas sistem dan keamanan dengan filter opsional.
     */
    public function index(Request $request): View
    {
        $jenisAksi = (string) $request->query('jenis_aksi', '');
        $tabel = (string) $request->query('tabel', '');
        $search = trim((string) $request->query('q', ''));

        $query = LogActivity::with('user')->orderByDesc('id_log');

        if (in_array($jenisAksi, self::ACTION_TYPES, true)) {
            $query->where('jenis_aksi', $jenisAksi);
        }

        if (in_array($tabel, self::TABLES, true)) {
            $query->where('tabel_terdampak', $tabel);
        }

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $inner->where('keterangan', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(25)->withQueryString();

        return view('admin.logs.index', compact('logs'));
    }
}
