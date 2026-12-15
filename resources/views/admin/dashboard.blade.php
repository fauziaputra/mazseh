<x-layouts.staff title="Dashboard Eksekutif" heading="Dashboard Eksekutif">
    @php
        $formatRupiah = fn (float $amount): string => 'Rp' . number_format($amount, 0, ',', '.');
    @endphp

    <div class="page-title">
        <div>
            <h1>Dashboard Eksekutif Admin</h1>
            <p>Ringkasan finansial, status armada, antrean operasional, dan jejak audit sistem MAZSEH.</p>
        </div>
        <div class="inline-actions">
            <a href="{{ route('admin.laporan.index') }}" class="btn btn-outline">
                <x-icon name="receipt" />
                <span>Laporan Keuangan</span>
            </a>
            <a href="{{ route('admin.mobil.create') }}" class="btn btn-primary">
                <x-icon name="plus" />
                <span>Tambah Unit</span>
            </a>
        </div>
    </div>

    <section class="stats-grid" aria-label="Ringkasan finansial dan armada">
        <div class="stat-card">
            <div class="stat-label"><span>Pendapatan Bersih</span><x-icon name="wallet" /></div>
            <span class="stat-value">{{ $formatRupiah((float) ($financial['pendapatan_bersih'] ?? 0)) }}</span>
            <span class="stat-note">Kotor {{ $formatRupiah((float) ($financial['pendapatan_kotor'] ?? 0)) }} &bull; Refund {{ $formatRupiah((float) ($financial['total_refund'] ?? 0)) }}</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Laba Bersih</span><x-icon name="chart" /></div>
            <span class="stat-value">{{ $formatRupiah((float) ($financial['laba_bersih'] ?? 0)) }}</span>
            <span class="stat-note">Biaya servis {{ $formatRupiah((float) ($financial['biaya_pemeliharaan'] ?? 0)) }}</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Armada Tersedia</span><x-icon name="car" /></div>
            <span class="stat-value">{{ $fleetStats['tersedia'] ?? 0 }}/{{ $fleetStats['total'] ?? 0 }}</span>
            <span class="stat-note">{{ $fleetStats['disewakan'] ?? 0 }} disewakan &bull; {{ $fleetStats['maintenance'] ?? 0 }} maintenance</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Total Transaksi</span><x-icon name="calendar" /></div>
            <span class="stat-value">{{ $financial['total_transaksi'] ?? 0 }}</span>
            <span class="stat-note">{{ $financial['transaksi_selesai'] ?? 0 }} aktif/selesai &bull; {{ $financial['transaksi_dibatalkan'] ?? 0 }} batal</span>
        </div>
    </section>

    <div class="quick-actions" style="grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); margin-bottom:28px;">
        <a href="{{ route('kasir.pembayaran.index', ['status' => 'pending']) }}" class="quick-action">
            <x-icon name="wallet" />
            <span>Pembayaran Pending ({{ $pendingQueues['pembayaran_pending'] ?? 0 }})</span>
        </a>
        <a href="{{ route('kasir.dokumen.index', ['status' => 'menunggu_validasi']) }}" class="quick-action">
            <x-icon name="shield" />
            <span>Dokumen Pending ({{ $pendingQueues['dokumen_pending'] ?? 0 }})</span>
        </a>
        <a href="{{ route('kasir.refund.index', ['status_refund' => 'menunggu_proses']) }}" class="quick-action">
            <x-icon name="receipt" />
            <span>Refund Pending ({{ $pendingQueues['refund_pending'] ?? 0 }})</span>
        </a>
        <a href="{{ route('admin.pemeliharaan.index', ['status' => 'aktif']) }}" class="quick-action">
            <x-icon name="wrench" />
            <span>Servis Aktif ({{ $fleetStats['maintenance'] ?? 0 }})</span>
        </a>
    </div>

    @php
        $defaultRange = 14;
        $visibleRevenue = $revenueTrend->slice(-$defaultRange);
        $maxRevenue = max(1, $visibleRevenue->max('total'));
        $revenueStartIndex = $revenueTrend->count() - $defaultRange;
        $statusTotal = $orderStatusDistribution->sum('count');
        $maxCarRentals = max(1, $topCars->max('total_sewa') ?? 0);
    @endphp

    <div class="dashboard-grid">
        <section class="panel" data-revenue-panel>
            <div class="panel-title">
                <div>
                    <h2>Pendapatan <span data-chart-range-label>{{ $defaultRange }}</span> hari</h2>
                    <p>Total pembayaran lunas per hari berdasarkan waktu verifikasi.</p>
                </div>
                <div class="chart-toolbar">
                    <div class="segmented" role="group" aria-label="Rentang grafik pendapatan" data-chart-ranges="revenue-chart">
                        @foreach([7, 14, 30] as $range)
                            <button type="button" data-range="{{ $range }}" aria-pressed="{{ $range === $defaultRange ? 'true' : 'false' }}">{{ $range }} hari</button>
                        @endforeach
                    </div>
                    <span class="badge blue" data-chart-total>{{ $formatRupiah((float) $visibleRevenue->sum('total')) }}</span>
                </div>
            </div>
            <div id="revenue-chart" class="chart-bars chart-bars-range" style="--cols:{{ $defaultRange }};" role="group" aria-label="Grafik pendapatan harian. Gunakan tombol panah untuk berpindah hari." data-chart>
                @foreach($revenueTrend as $index => $day)
                    <div class="chart-column" tabindex="{{ $day['is_today'] ? 0 : -1 }}" data-value="{{ $day['total'] }}" data-title="{{ $day['label'] }}{{ $day['is_today'] ? ' (hari ini)' : '' }}" data-detail="{{ $formatRupiah($day['total']) }} &bull; {{ $day['count'] }} pembayaran" aria-label="{{ $day['label'] }}: {{ $formatRupiah($day['total']) }}, {{ $day['count'] }} pembayaran" @if($index < $revenueStartIndex) hidden @endif>
                        <span class="chart-bar {{ $day['is_today'] ? 'is-today' : '' }}" style="height:{{ max(2, round($day['total'] / $maxRevenue * 100)) }}%"></span>
                        <small>{{ $day['day'] }}</small>
                    </div>
                @endforeach
            </div>
            <div class="chart-caption">
                <span><span data-chart-start>{{ $visibleRevenue->first()['label'] }}</span> &ndash; hari ini</span>
                <span>Rata-rata <span data-chart-average>{{ $formatRupiah((float) $visibleRevenue->avg('total')) }}</span>/hari &bull; Puncak <span data-chart-peak>{{ $formatRupiah((float) $visibleRevenue->max('total')) }}</span></span>
            </div>
        </section>

        <section class="panel" data-status-chart>
            <div class="panel-title">
                <div>
                    <h2>Status Pesanan</h2>
                    <p>{{ $statusTotal }} pesanan tercatat di seluruh kanal.</p>
                </div>
            </div>
            <div class="status-stack" aria-hidden="true">
                @foreach($orderStatusDistribution as $key => $status)
                    @if($status['count'] > 0)
                        <span class="tone-{{ $status['badge'] }}" data-status="{{ $key }}" style="width:{{ round($status['count'] / $statusTotal * 100, 2) }}%" title="{{ $status['label'] }}: {{ $status['count'] }}"></span>
                    @endif
                @endforeach
            </div>
            @foreach($orderStatusDistribution as $key => $status)
                <a href="{{ route('kasir.transaksi.index', ['status' => $key]) }}" class="meter-row" data-status="{{ $key }}" style="color:var(--ink);">
                    <span>{{ $status['label'] }}</span>
                    <strong>{{ $status['count'] }} <small style="display:inline;">({{ $statusTotal > 0 ? round($status['count'] / $statusTotal * 100) : 0 }}%)</small></strong>
                    <span class="meter-track"><span class="meter-fill tone-{{ $status['badge'] }}" style="width:{{ $statusTotal > 0 ? round($status['count'] / $statusTotal * 100, 2) : 0 }}%"></span></span>
                </a>
            @endforeach
        </section>
    </div>

    <section class="panel" style="margin-bottom:28px;">
        <div class="panel-title">
            <div>
                <h2>Unit Terlaris</h2>
                <p>Lima unit dengan jumlah pesanan terbanyak (pesanan batal tidak dihitung).</p>
            </div>
            <a href="{{ route('admin.laporan.index') }}" class="text-link">
                <span>Laporan</span>
                <x-icon name="arrow" />
            </a>
        </div>
        @forelse($topCars as $index => $car)
            <div class="meter-row">
                <span><strong>{{ $index + 1 }}. {{ $car['nama'] }}</strong><small>{{ $car['plat_nomor'] }} &bull; omzet {{ $formatRupiah($car['omzet']) }}</small></span>
                <strong>{{ $car['total_sewa'] }} pesanan</strong>
                <span class="meter-track"><span class="meter-fill tone-orange" style="width:{{ round($car['total_sewa'] / $maxCarRentals * 100, 2) }}%"></span></span>
            </div>
        @empty
            <div class="table-empty">
                <p class="small">Belum ada pesanan untuk diperingkat.</p>
            </div>
        @endforelse
    </section>

    <div class="dashboard-grid admin-grid">
        <section class="table-panel">
            <div class="panel-title">
                <div>
                    <h2 id="recent-transactions-heading">Transaksi Terbaru</h2>
                    <p>Lima transaksi terakhir dari seluruh kanal pemesanan.</p>
                </div>
                <a href="{{ route('kasir.transaksi.index') }}" class="text-link">
                    <span>Semua Transaksi</span>
                    <x-icon name="arrow" />
                </a>
            </div>
            <div class="table-scroll" tabindex="0" role="region" aria-labelledby="recent-transactions-heading">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Pesanan</th>
                            <th scope="col">Pelanggan</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentTransactions as $order)
                            <tr>
                                <th scope="row">
                                    <a href="{{ route('kasir.transaksi.show', $order->id_transaksi) }}" class="text-link" style="min-height:auto;">
                                        <strong class="od-nowrap">{{ $order->kode_booking }}</strong>
                                    </a>
                                    <small>{{ $order->mobil->merk_model ?? '-' }}</small>
                                </th>
                                <td>
                                    <strong>{{ $order->user->name ?? '-' }}</strong>
                                    <small>{{ $order->tanggal_mulai?->translatedFormat('d M') }} &ndash; {{ $order->tanggal_selesai?->translatedFormat('d M Y') }}</small>
                                </td>
                                <td><span class="badge {{ $order->status_badge_class }}">{{ $order->status_label }}</span></td>
                                <td class="text-right"><strong>{{ $order->formatted_total }}</strong></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="table-empty">Belum ada transaksi tercatat.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-title">
                <div>
                    <h2>Status Armada &amp; Akses Cepat</h2>
                    <p>{{ $fleetStats['total'] ?? 0 }} unit terdaftar di katalog.</p>
                </div>
            </div>
            @foreach(['tersedia' => 'Tersedia', 'disewakan' => 'Disewakan', 'maintenance' => 'Maintenance'] as $key => $label)
                <a href="{{ route('admin.mobil.index', ['status' => $key]) }}" class="fleet-summary">
                    <span>{{ $label }}</span>
                    <strong>{{ $fleetStats[$key] ?? 0 }} unit</strong>
                </a>
            @endforeach
            <div class="quick-actions spaced">
                <a href="{{ route('admin.mobil.index') }}" class="quick-action"><x-icon name="car" /><span>Kelola Armada</span></a>
                <a href="{{ route('admin.kategori.index') }}" class="quick-action"><x-icon name="folder" /><span>Kategori Mobil</span></a>
                <a href="{{ route('admin.users.index') }}" class="quick-action"><x-icon name="users" /><span>Kelola Pengguna</span></a>
                <a href="{{ route('kasir.dashboard') }}" class="quick-action"><x-icon name="dashboard" /><span>Panel Kasir</span></a>
            </div>
        </section>
    </div>

    <section class="table-panel" style="margin-top:24px;">
        <div class="panel-title">
            <div>
                <h2 id="recent-logs-heading">Log Aktivitas Terbaru</h2>
                <p>Delapan peristiwa audit dan keamanan terakhir.</p>
            </div>
            <a href="{{ route('admin.logs.index') }}" class="text-link">
                <span>Lihat Audit Log</span>
                <x-icon name="arrow" />
            </a>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="recent-logs-heading">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Aktor</th>
                        <th scope="col">Aksi</th>
                        <th scope="col">Tabel</th>
                        <th scope="col">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentLogs as $log)
                        <tr>
                            <td class="od-nowrap">{{ $log->waktu_kejadian?->translatedFormat('d M Y, H:i') ?? '-' }}</td>
                            <td>
                                <strong>{{ $log->user->name ?? 'Sistem / Tamu' }}</strong>
                                <small>{{ $log->ip_address ?? '-' }}</small>
                            </td>
                            <td>
                                <span class="badge {{ $log->action_badge_class }}">
                                    {{ $log->jenis_aksi }}
                                </span>
                            </td>
                            <td><code>{{ $log->tabel_terdampak }}</code></td>
                            <td>{{ $log->keterangan }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="table-empty">Belum ada catatan aktivitas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-chart-interactions />
</x-layouts.staff>
