<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Cetak Laporan Keuangan | MAZSEH</title>
    <x-brand-icons />
    <link rel="stylesheet" href="{{ asset('css/mazseh.css') }}">
    <style>
        body { background: #fff; color: #0f172a; }
        .print-container { max-width: 1000px; margin: 24px auto; padding: 0 20px 40px; }
        .print-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 24px; }
        .print-header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0f172a; padding-bottom: 16px; margin-bottom: 24px; }
        .print-summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 24px; }
        .print-box { border: 1px solid #cbd5e1; border-radius: 10px; padding: 12px; }
        .print-box small { display: block; color: #475569; margin-bottom: 4px; }
        .print-box strong { font-size: 18px; }
        @media print {
            .print-toolbar { display: none; }
            .print-container { margin: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    @php
        $formatRupiah = fn (float $amount): string => ($amount < 0 ? '-' : '') . 'Rp' . number_format(abs($amount), 0, ',', '.');
    @endphp

    <main class="print-container">
        <div class="print-toolbar">
            <a href="{{ route('admin.laporan.index', array_filter(['start_date' => $startDate, 'end_date' => $endDate])) }}" class="btn btn-outline">
                <x-icon name="back" />
                <span>Kembali ke Laporan</span>
            </a>
            <button type="button" id="print-report-btn" class="btn btn-dark">
                <x-icon name="print" />
                <span>Cetak / Simpan PDF</span>
            </button>
        </div>

        <header class="print-header">
            <div class="brand">
                <x-brand-symbol />
                <div>
                    <span class="brand-name">MAZ<span>SEH</span></span>
                    <p class="small muted">PT MAZSEH RENTAL NUSANTARA &bull; Laporan Keuangan &amp; Operasional</p>
                </div>
            </div>
            <div style="text-align:right;">
                <strong>Periode: {{ $startDate ?? 'Semua' }} &ndash; {{ $endDate ?? 'Sekarang' }}</strong>
                <p class="tiny muted">Dicetak {{ now()->translatedFormat('d F Y, H:i') }} WIB</p>
            </div>
        </header>

        <section class="print-summary" aria-label="Ringkasan keuangan cetak">
            <div class="print-box">
                <small>Pendapatan Kotor</small>
                <strong>{{ $formatRupiah((float) $summary['pendapatan_kotor']) }}</strong>
            </div>
            <div class="print-box">
                <small>Total Refund</small>
                <strong>{{ $formatRupiah((float) $summary['total_refund']) }}</strong>
            </div>
            <div class="print-box">
                <small>Biaya Pemeliharaan</small>
                <strong>{{ $formatRupiah((float) $summary['biaya_pemeliharaan']) }}</strong>
            </div>
            <div class="print-box">
                <small>Laba Bersih</small>
                <strong>{{ $formatRupiah((float) $summary['laba_bersih']) }}</strong>
            </div>
        </section>

        <section style="margin-bottom:28px;">
            <h2 style="margin-bottom:12px;">Daftar Transaksi ({{ $transactions->count() }})</h2>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel transaksi laporan cetak">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Kode Booking</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Armada</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $order)
                            <tr>
                                <th scope="row">{{ $order->kode_booking ?? '#' . $order->id_transaksi }}</th>
                                <td>{{ $order->user->name ?? '-' }}</td>
                                <td>{{ $order->mobil->merk_model ?? '-' }}</td>
                                <td>{{ $order->tanggal_mulai?->format('Y-m-d') }} &ndash; {{ $order->tanggal_selesai?->format('Y-m-d') }}</td>
                                <td>{{ $order->status_label }}</td>
                                <td class="text-right">{{ $order->formatted_total }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="table-empty">Tidak ada transaksi pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section>
            <h2 style="margin-bottom:12px;">Biaya Pemeliharaan Armada ({{ $maintenanceRecords->count() }})</h2>
            <div class="table-scroll" tabindex="0" role="region" aria-label="Tabel pemeliharaan laporan cetak">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Armada</th>
                            <th scope="col">Jenis Perawatan</th>
                            <th scope="col">Tanggal Masuk</th>
                            <th scope="col">Tanggal Selesai</th>
                            <th scope="col" class="text-right">Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($maintenanceRecords as $record)
                            <tr>
                                <th scope="row">{{ $record->mobil->merk_model ?? '-' }} ({{ $record->mobil->plat_nomor ?? '-' }})</th>
                                <td>{{ $record->jenis_perawatan }}</td>
                                <td>{{ $record->tanggal_masuk?->format('Y-m-d') ?? '-' }}</td>
                                <td>{{ $record->tanggal_selesai?->format('Y-m-d') ?? 'Aktif' }}</td>
                                <td class="text-right">{{ $record->formatted_cost }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="table-empty">Tidak ada catatan pemeliharaan pada periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
        document.getElementById('print-report-btn')?.addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
