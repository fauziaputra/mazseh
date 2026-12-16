<x-layouts.staff title="Laporan Keuangan" heading="Laporan Keuangan">
    @php
        $formatRupiah = fn (float $amount): string => ($amount < 0 ? '-' : '') . 'Rp' . number_format(abs($amount), 0, ',', '.');
        $queryParams = array_filter([
            'start_date' => $startDate,
            'end_date' => $endDate,
        ]);
    @endphp

    <div class="page-title">
        <div>
            <h1>Laporan Keuangan &amp; Operasional</h1>
            <p>
                @if($startDate || $endDate)
                    Periode {{ $startDate ?? 'awal' }} s.d. {{ $endDate ?? 'sekarang' }}.
                @else
                    Rekapitulasi seluruh periode transaksi dan biaya pemeliharaan armada.
                @endif
            </p>
        </div>
        <div class="inline-actions">
            <a href="{{ route('admin.laporan.export-csv', $queryParams) }}" data-full-load class="btn btn-outline">
                <x-icon name="download" />
                <span>Export CSV</span>
            </a>
            <a href="{{ route('admin.laporan.print', $queryParams) }}" target="_blank" rel="noopener" class="btn btn-primary">
                <x-icon name="print" />
                <span>Cetak Laporan</span>
            </a>
        </div>
    </div>

    <section class="panel" style="margin-bottom:24px;">
        <search>
            <form action="{{ route('admin.laporan.index') }}" method="GET" class="inline-actions" style="flex-wrap:wrap; align-items:flex-end;" aria-label="Filter rentang tanggal laporan">
                <div class="field" style="margin:0;">
                    <label for="start_date">Tanggal Mulai</label>
                    <input id="start_date" name="start_date" type="date" value="{{ $startDate ?? '' }}">
                </div>
                <div class="field" style="margin:0;">
                    <label for="end_date">Tanggal Selesai</label>
                    <input id="end_date" name="end_date" type="date" value="{{ $endDate ?? '' }}">
                </div>
                <button type="submit" class="btn btn-dark">
                    <x-icon name="search" />
                    <span>Tampilkan</span>
                </button>
                @if($startDate || $endDate)
                    <a href="{{ route('admin.laporan.index') }}" class="btn btn-ghost">Reset</a>
                @endif
            </form>
        </search>
    </section>

    <section class="stats-grid" aria-label="Ringkasan keuangan">
        <div class="stat-card">
            <div class="stat-label"><span>Pendapatan Kotor</span><x-icon name="wallet" /></div>
            <span class="stat-value">{{ $formatRupiah((float) $summary['pendapatan_kotor']) }}</span>
            <span class="stat-note">Total pembayaran berstatus lunas</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Total Refund</span><x-icon name="receipt" /></div>
            <span class="stat-value">{{ $formatRupiah((float) $summary['total_refund']) }}</span>
            <span class="stat-note">Pendapatan bersih {{ $formatRupiah((float) $summary['pendapatan_bersih']) }}</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Biaya Pemeliharaan</span><x-icon name="wrench" /></div>
            <span class="stat-value">{{ $formatRupiah((float) $summary['biaya_pemeliharaan']) }}</span>
            <span class="stat-note">{{ $maintenanceRecords->count() }} catatan servis</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Laba Bersih</span><x-icon name="chart" /></div>
            <span class="stat-value @if((float) $summary['laba_bersih'] < 0) is-negative @endif">{{ $formatRupiah((float) $summary['laba_bersih']) }}</span>
            <span class="stat-note">{{ $summary['total_transaksi'] }} transaksi ({{ $summary['transaksi_selesai'] }} aktif/selesai, {{ $summary['transaksi_dibatalkan'] }} batal)</span>
        </div>
    </section>

    <section class="table-panel" style="margin-bottom:24px;">
        <div class="panel-title">
            <div>
                <h2 id="laporan-transaksi-heading">Rincian Transaksi</h2>
                <p>{{ $transactions->total() }} transaksi ditemukan pada periode ini.</p>
            </div>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="laporan-transaksi-heading">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Kode Booking</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Armada</th>
                        <th scope="col">Jadwal Sewa</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transactions as $order)
                        <tr>
                            <th scope="row">
                                <strong class="od-nowrap">{{ $order->kode_booking ?? '#' . $order->id_transaksi }}</strong>
                                <small>{{ $order->waktu_pesan?->translatedFormat('d M Y, H:i') ?? '-' }}</small>
                            </th>
                            <td>{{ $order->user->name ?? '-' }}</td>
                            <td>
                                <strong>{{ $order->mobil->merk_model ?? '-' }}</strong>
                                <small>{{ $order->mobil->plat_nomor ?? '-' }}</small>
                            </td>
                            <td class="od-nowrap">{{ $order->tanggal_mulai?->translatedFormat('d M Y') }} &ndash; {{ $order->tanggal_selesai?->translatedFormat('d M Y') }}</td>
                            <td>
                                <span class="badge {{ $order->status_badge_class }}">{{ $order->status_label }}</span>
                                @if($order->pembayaran)
                                    <small>{{ $order->pembayaran->status_label }}</small>
                                @endif
                            </td>
                            <td class="text-right"><strong>{{ $order->formatted_total }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="table-empty">Tidak ada transaksi pada rentang tanggal ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($transactions->total() > 0)
                    Menampilkan {{ $transactions->firstItem() }}&ndash;{{ $transactions->lastItem() }} dari {{ $transactions->total() }} transaksi
                @else
                    0 transaksi
                @endif
            </span>
            @if($transactions->hasPages())
                <div class="inline-actions">
                    @if(! $transactions->onFirstPage())
                        <a href="{{ $transactions->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>
                    @endif
                    @if($transactions->hasMorePages())
                        <a href="{{ $transactions->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>
                    @endif
                </div>
            @endif
        </div>
    </section>

    <section class="table-panel">
        <div class="panel-title">
            <div>
                <h2 id="laporan-pemeliharaan-heading">Rincian Biaya Pemeliharaan Armada</h2>
                <p>{{ $maintenanceRecords->count() }} catatan pemeliharaan.</p>
            </div>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="laporan-pemeliharaan-heading">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Unit</th>
                        <th scope="col">Jenis Perawatan</th>
                        <th scope="col">Tanggal Masuk</th>
                        <th scope="col">Tanggal Selesai</th>
                        <th scope="col" class="text-right">Biaya</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($maintenanceRecords as $record)
                        <tr>
                            <th scope="row">
                                <strong>{{ $record->mobil->merk_model ?? '-' }}</strong>
                                <small>{{ $record->mobil->plat_nomor ?? '-' }}</small>
                            </th>
                            <td>
                                <strong>{{ $record->jenis_perawatan }}</strong>
                                @if($record->keterangan_bengkel)
                                    <small>{{ $record->keterangan_bengkel }}</small>
                                @endif
                            </td>
                            <td class="od-nowrap">{{ $record->tanggal_masuk?->translatedFormat('d M Y') ?? '-' }}</td>
                            <td class="od-nowrap">{{ $record->tanggal_selesai?->translatedFormat('d M Y') ?? 'Masih di bengkel' }}</td>
                            <td class="text-right"><strong>{{ $record->formatted_cost }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty">Tidak ada catatan pemeliharaan pada rentang tanggal ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.staff>
