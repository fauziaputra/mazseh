<x-layouts.staff title="Audit Log Aktivitas" heading="Audit Log">
    @php
        $jenisAksi = (string) request()->query('jenis_aksi', '');
        $tabel = (string) request()->query('tabel', '');
        $search = trim((string) request()->query('q', ''));
    @endphp

    <div class="page-title">
        <div>
            <h1>Audit Log Aktivitas &amp; Keamanan</h1>
            <p>Jejak perubahan data dan deteksi anomali keamanan pada seluruh modul MAZSEH.</p>
        </div>
    </div>

    <section class="table-panel">
        <search>
            <form class="table-tools" action="{{ route('admin.logs.index') }}" method="GET" aria-label="Filter log aktivitas">
                <div class="search-field">
                    <x-icon name="search" />
                    <label for="logs-search" class="sr-only">Cari keterangan atau alamat IP</label>
                    <input id="logs-search" name="q" type="search" value="{{ $search }}" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="Cari keterangan atau IP address">
                </div>
                <div class="inline-actions">
                    <label for="logs-aksi" class="sr-only">Filter jenis aksi</label>
                    <select id="logs-aksi" name="jenis_aksi">
                        <option value="">Semua aksi</option>
                        @foreach(\App\Http\Controllers\Admin\LogActivityController::ACTION_TYPES as $action)
                            <option value="{{ $action }}" @selected($jenisAksi === $action)>{{ $action }}</option>
                        @endforeach
                    </select>

                    <label for="logs-tabel" class="sr-only">Filter tabel terdampak</label>
                    <select id="logs-tabel" name="tabel">
                        <option value="">Semua tabel</option>
                        @foreach(\App\Http\Controllers\Admin\LogActivityController::TABLES as $tableName)
                            <option value="{{ $tableName }}" @selected($tabel === $tableName)>{{ $tableName }}</option>
                        @endforeach
                    </select>

                    <button type="submit" class="btn btn-dark">
                        <x-icon name="search" />
                        <span>Terapkan</span>
                    </button>
                    @if($jenisAksi !== '' || $tabel !== '' || $search !== '')
                        <a href="{{ route('admin.logs.index') }}" class="btn btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </search>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar audit log aktivitas">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Pengguna</th>
                        <th scope="col">Aksi</th>
                        <th scope="col">Tabel</th>
                        <th scope="col">IP Address</th>
                        <th scope="col">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($logs as $log)
                        <tr>
                            <th scope="row" class="od-nowrap">{{ $log->waktu_kejadian?->translatedFormat('d M Y, H:i:s') ?? '-' }}</th>
                            <td>
                                <strong>{{ $log->user->name ?? 'Sistem / Tamu' }}</strong>
                                @if($log->user)
                                    <small>{{ $log->user->email }}</small>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ in_array($log->jenis_aksi, ['DELETE', 'LOGIN_FAILED', 'SQLI_ATTEMPT'], true) ? 'red' : ($log->jenis_aksi === 'UPDATE' ? 'amber' : 'green') }}">
                                    {{ $log->jenis_aksi }}
                                </span>
                            </td>
                            <td><code>{{ $log->tabel_terdampak }}</code></td>
                            <td class="od-nowrap">{{ $log->ip_address ?? '-' }}</td>
                            <td>{{ $log->keterangan }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="table-empty">Tidak ada catatan log yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($logs->total() > 0)
                    Menampilkan {{ $logs->firstItem() }}&ndash;{{ $logs->lastItem() }} dari {{ $logs->total() }} log
                @else
                    0 log
                @endif
            </span>
            @if($logs->hasPages())
                <div class="inline-actions">
                    @if(! $logs->onFirstPage())
                        <a href="{{ $logs->previousPageUrl() }}" class="btn btn-outline btn-small" rel="prev"><x-icon name="back" /><span>Sebelumnya</span></a>
                    @endif
                    @if($logs->hasMorePages())
                        <a href="{{ $logs->nextPageUrl() }}" class="btn btn-outline btn-small" rel="next"><span>Berikutnya</span><x-icon name="arrow" /></a>
                    @endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
