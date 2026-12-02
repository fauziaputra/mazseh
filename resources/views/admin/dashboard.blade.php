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
                                <span class="badge {{ in_array($log->jenis_aksi, ['DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT'], true) ? 'red' : ($log->jenis_aksi === 'UPDATE' ? 'amber' : 'green') }}">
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
</x-layouts.staff>
