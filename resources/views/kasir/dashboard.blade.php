<x-layouts.staff title="Ringkasan" heading="Ringkasan">
    @php
        $maxDailyIncome = max(1, $dailyIncome->max('total'));
        $formatRupiah = fn (float $amount): string => 'Rp' . number_format($amount, 0, ',', '.');
        $formatShort = function (float $amount): string {
            if ($amount >= 1000000) {
                return rtrim(rtrim(number_format($amount / 1000000, 1, ',', '.'), '0'), ',') . ' jt';
            }

            return $amount > 0 ? number_format($amount / 1000, 0, ',', '.') . ' rb' : '0';
        };
    @endphp

    <div class="page-title">
        <div>
            <h1>Halo, {{ Str::words(Auth::user()->name, 1, '') }}</h1>
            <p>Verifikasi pembayaran masuk, kelola transaksi walk-in, refund, dan dokumen pelanggan hari ini.</p>
        </div>
        <div class="inline-actions">
            <a href="{{ route('kasir.transaksi.create') }}" class="btn btn-outline">
                <x-icon name="plus" />
                <span>Walk-in</span>
            </a>
            <a href="{{ route('kasir.pembayaran.index') }}" class="btn btn-primary">
                <x-icon name="wallet" />
                <span>Buka antrean verifikasi</span>
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <section class="stats-grid" aria-label="Statistik kasir">
        <div class="stat-card">
            <div class="stat-label">
                <span>Menunggu verifikasi</span>
                <x-icon name="clock" />
            </div>
            <span class="stat-value">{{ $awaitingCount }}</span>
            <span class="stat-note">Bukti bayar dari pelanggan</span>
        </div>
        <div class="stat-card">
            <div class="stat-label">
                <span>Kas masuk hari ini</span>
                <x-icon name="wallet" />
            </div>
            <span class="stat-value">{{ $formatRupiah($receivedTodayTotal) }}</span>
            <span class="stat-note">{{ $receivedTodayCount }} pembayaran diverifikasi</span>
        </div>
        <div class="stat-card">
            <div class="stat-label">
                <span>Belum dibayar</span>
                <x-icon name="receipt" />
            </div>
            <span class="stat-value">{{ $unpaidCount }}</span>
            <span class="stat-note">Pesanan belum kirim pembayaran</span>
        </div>
        <div class="stat-card">
            <div class="stat-label">
                <span>Serah-terima hari ini</span>
                <x-icon name="key" />
            </div>
            <span class="stat-value">{{ $handoversTodayCount }}</span>
            <span class="stat-note">{{ $stats['sedang_disewa'] ?? 0 }} sedang disewa &bull; {{ $stats['jadwal_kembali_hari_ini'] ?? 0 }} kembali hari ini</span>
        </div>
    </section>

    <div class="quick-actions" style="grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); margin-bottom:28px;">
        <a href="{{ route('kasir.pembayaran.index', ['status' => 'pending']) }}" class="quick-action">
            <x-icon name="wallet" />
            <span>Pembayaran Pending ({{ $stats['pembayaran_pending'] ?? 0 }})</span>
        </a>
        <a href="{{ route('kasir.transaksi.index', ['status' => 'sedang_disewa']) }}" class="quick-action">
            <x-icon name="car" />
            <span>Sedang Disewa ({{ $stats['sedang_disewa'] ?? 0 }})</span>
        </a>
        <a href="{{ route('kasir.refund.index', ['status_refund' => 'menunggu_proses']) }}" class="quick-action">
            <x-icon name="receipt" />
            <span>Refund Pending ({{ $stats['refund_pending'] ?? 0 }})</span>
        </a>
        <a href="{{ route('kasir.dokumen.index', ['status' => 'menunggu_validasi']) }}" class="quick-action">
            <x-icon name="shield" />
            <span>Dokumen Pending ({{ $stats['dokumen_pending'] ?? 0 }})</span>
        </a>
    </div>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="panel-title">
                <div>
                    <h2>Kas masuk 7 hari</h2>
                    <p>Total pembayaran lunas per hari.</p>
                </div>
                <span class="badge blue">{{ $formatRupiah((float) $dailyIncome->sum('total')) }}</span>
            </div>
            <div class="chart-bars chart-bars-7" role="group" aria-label="Grafik kas masuk tujuh hari terakhir. Gunakan tombol panah untuk berpindah hari." data-chart>
                @foreach($dailyIncome as $day)
                    <div class="chart-column" tabindex="{{ $day['is_today'] ? 0 : -1 }}" data-title="{{ $day['is_today'] ? 'Hari ini' : $day['label'] }}" data-detail="{{ $formatRupiah($day['total']) }} kas masuk" aria-label="{{ $day['is_today'] ? 'Hari ini' : $day['label'] }}: {{ $formatRupiah($day['total']) }}">
                        <span class="chart-value">{{ $formatShort($day['total']) }}</span>
                        <span class="chart-bar {{ $day['is_today'] ? 'is-today' : '' }}" style="height:{{ max(2, round($day['total'] / $maxDailyIncome * 100)) }}%"></span>
                        <small>{{ $day['is_today'] ? 'Hari ini' : $day['label'] }}</small>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-title">
                <div>
                    <h2>Jadwal serah-terima</h2>
                    <p>Pesanan lunas untuk hari ini dan besok.</p>
                </div>
            </div>
            @forelse($handovers as $handover)
                <div class="fleet-summary">
                    <div>
                        <strong class="small" style="display:block;">{{ $handover->mobil->merk_model }}</strong>
                        <span class="tiny muted">{{ $handover->kode_booking }} &bull; {{ $handover->user->name }}</span>
                    </div>
                    <span class="badge {{ $handover->tanggal_mulai->isToday() ? 'amber' : '' }}">
                        <x-icon name="clock" />
                        {{ $handover->tanggal_mulai->isToday() ? 'Hari ini' : 'Besok' }}, {{ $handover->waktu_ambil }}
                    </span>
                </div>
            @empty
                <div class="table-empty">
                    <p class="small">Belum ada serah-terima unit untuk hari ini dan besok.</p>
                </div>
            @endforelse
        </section>
    </div>

    @php
        $maxShiftCount = max(1, $shift['hourly']->max('count'));
        $shiftVerifications = $shift['approved_count'] + $shift['rejected_count'];
    @endphp

    <div class="dashboard-grid">
        <section class="panel">
            <div class="panel-title">
                <div>
                    <h2>Verifikasi saya hari ini</h2>
                    <p>Jumlah pembayaran yang Anda proses per blok 3 jam.</p>
                </div>
                <span class="badge blue">{{ $shiftVerifications }} diproses</span>
            </div>
            <div class="chart-bars chart-bars-8" role="group" aria-label="Grafik verifikasi pembayaran Anda hari ini per tiga jam, total {{ $shiftVerifications }}. Gunakan tombol panah untuk berpindah blok jam." data-chart>
                @foreach($shift['hourly'] as $block)
                    <div class="chart-column" tabindex="{{ $block['is_current'] ? 0 : -1 }}" data-title="{{ $block['range'] }}{{ $block['is_current'] ? ' (sekarang)' : '' }}" data-detail="{{ $block['count'] }} verifikasi &bull; {{ $formatRupiah($block['total']) }} diterima" aria-label="{{ $block['range'] }}: {{ $block['count'] }} verifikasi, {{ $formatRupiah($block['total']) }} diterima">
                        <span class="chart-value">{{ $block['count'] }}</span>
                        <span class="chart-bar {{ $block['is_current'] ? 'is-today' : '' }}" style="height:{{ max(2, round($block['count'] / $maxShiftCount * 100)) }}%"></span>
                        <small>{{ $block['label'] }}</small>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="panel">
            <div class="panel-title">
                <div>
                    <h2>Ringkasan shift</h2>
                    <p>Hasil kerja Anda sejak 00.00 hari ini.</p>
                </div>
            </div>
            <div class="fleet-summary">
                <span>Pembayaran diterima</span>
                <strong>{{ $shift['approved_count'] }}</strong>
            </div>
            <div class="fleet-summary">
                <span>Pembayaran ditolak</span>
                <strong>{{ $shift['rejected_count'] }}</strong>
            </div>
            <div class="fleet-summary">
                <span>Nominal diterima</span>
                <strong>{{ $formatRupiah($shift['approved_total']) }}</strong>
            </div>
            <div class="fleet-summary">
                <span>Tingkat penerimaan</span>
                <strong>{{ $shiftVerifications > 0 ? round($shift['approved_count'] / $shiftVerifications * 100) : 0 }}%</strong>
            </div>
        </section>
    </div>

    @php
        $verificationRows =$queue->isNotEmpty() ? $queue : $pendingPayments;
    @endphp

    <section class="table-panel">
        <div class="panel-title">
            <div>
                <h2 id="antrean-verifikasi-heading">Antrean verifikasi</h2>
                <p>Diurutkan dari konfirmasi pembayaran paling lama.</p>
            </div>
            <a href="{{ route('kasir.pembayaran.index', ['status' => 'pending']) }}" class="text-link">
                <span>Lihat semua</span>
                <x-icon name="arrow" />
            </a>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="antrean-verifikasi-heading">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Pesanan</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Metode</th>
                        <th scope="col">Dikirim</th>
                        <th scope="col" class="text-right">Jumlah</th>
                        <th scope="col"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($verificationRows as $payment)
                        <tr>
                            <th scope="row">
                                <strong class="od-nowrap">{{ $payment->transaksi->kode_booking }}</strong>
                                <small>{{ $payment->transaksi->mobil->merk_model }}</small>
                            </th>
                            <td>
                                <strong>{{ $payment->transaksi->user->name }}</strong>
                                <small>{{ $payment->transaksi->user->phone ?? $payment->transaksi->user->email }}</small>
                            </td>
                            <td>{{ $payment->metode_pembayaran }}</td>
                            <td>
                                @if($payment->waktu_bayar)
                                    <strong>{{ $payment->waktu_bayar->diffForHumans() }}</strong>
                                    <small>{{ $payment->waktu_bayar->translatedFormat('d M Y, H:i') }} WIB</small>
                                @else
                                    <strong>Menunggu konfirmasi</strong>
                                    <small>Belum kirim bukti bayar</small>
                                @endif
                            </td>
                            <td class="text-right"><strong>{{ $payment->formatted_amount }}</strong></td>
                            <td class="text-right">
                                <a href="{{ route('kasir.payments.show', $payment->id_pembayaran) }}" class="btn btn-outline btn-small">Periksa</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty">
                                <x-icon name="check" style="color:var(--green);" />
                                <span>Semua pembayaran sudah diverifikasi.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="table-panel" style="margin-top:24px;">
        <div class="panel-title">
            <div>
                <h2 id="sewa-aktif-heading">Sewa Aktif &amp; Terkonfirmasi</h2>
                <p>Pesanan yang siap diserahterimakan atau sedang berjalan di pelanggan.</p>
            </div>
            <a href="{{ route('kasir.transaksi.index') }}" class="text-link">
                <span>Semua transaksi</span>
                <x-icon name="arrow" />
            </a>
        </div>
        <div class="table-scroll" tabindex="0" role="region" aria-labelledby="sewa-aktif-heading">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Pesanan</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Jadwal Sewa</th>
                        <th scope="col">Status</th>
                        <th scope="col"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($activeRentals as $rental)
                        <tr>
                            <th scope="row">
                                <strong class="od-nowrap">{{ $rental->kode_booking }}</strong>
                                <small>{{ $rental->mobil->merk_model ?? '-' }} &bull; {{ $rental->mobil->plat_nomor ?? '-' }}</small>
                            </th>
                            <td>
                                <strong>{{ $rental->user->name ?? '-' }}</strong>
                                <small>{{ $rental->user->phone ?? $rental->user->email ?? '-' }}</small>
                            </td>
                            <td class="od-nowrap">
                                <strong>{{ $rental->tanggal_mulai?->translatedFormat('d M Y') }} &ndash; {{ $rental->tanggal_selesai?->translatedFormat('d M Y') }}</strong>
                                <small>{{ $rental->waktu_ambil }} WIB &bull; {{ $rental->opsi_pengemudi }}</small>
                            </td>
                            <td>
                                <span class="badge {{ $rental->status_badge_class }}">{{ $rental->status_label }}</span>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('kasir.transaksi.show', $rental->id_transaksi) }}" class="btn btn-outline btn-small btn-icon" aria-label="Detail {{ $rental->kode_booking }}" title="Detail {{ $rental->kode_booking }}"><x-icon name="eye" /></a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty">
                                <x-icon name="car" />
                                <span>Belum ada sewa aktif atau terkonfirmasi saat ini.</span>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-chart-interactions />
</x-layouts.staff>
