<x-layouts.staff title="Pemeliharaan Armada" heading="Pemeliharaan Armada">
    @php
        $idMobil = (string) request()->query('id_mobil', '');
        $status = (string) request()->query('status', '');
    @endphp

    <div class="page-title">
        <div>
            <h1>Pemeliharaan &amp; Servis Armada</h1>
            <p>Catat jadwal bengkel, pantau biaya perawatan, dan sinkronkan status ketersediaan unit secara otomatis.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <div class="two-col">
        <section class="table-panel">
            <search>
                <form class="table-tools" action="{{ route('admin.pemeliharaan.index') }}" method="GET" aria-label="Filter riwayat pemeliharaan">
                    <div class="inline-actions" style="flex:1;">
                        <label for="filter-mobil" class="sr-only">Filter unit mobil</label>
                        <select id="filter-mobil" name="id_mobil">
                            <option value="">Semua unit</option>
                            @foreach($cars as $car)
                                <option value="{{ $car->id_mobil }}" @selected((string) $car->id_mobil === $idMobil)>{{ $car->merk_model }} ({{ $car->plat_nomor }})</option>
                            @endforeach
                        </select>

                        <label for="filter-status" class="sr-only">Filter status pemeliharaan</label>
                        <select id="filter-status" name="status">
                            <option value="">Semua status</option>
                            <option value="aktif" @selected($status === 'aktif')>Sedang di Bengkel (Aktif)</option>
                            <option value="selesai" @selected($status === 'selesai')>Selesai</option>
                        </select>

                        <button type="submit" class="btn btn-dark">
                            <x-icon name="search" />
                            <span>Terapkan</span>
                        </button>
                        @if($idMobil !== '' || $status !== '')
                            <a href="{{ route('admin.pemeliharaan.index') }}" class="btn btn-ghost">Reset</a>
                        @endif
                    </div>
                </form>
            </search>

            <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar catatan pemeliharaan armada">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Unit &amp; Perawatan</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col" class="text-right">Biaya</th>
                            <th scope="col">Status &amp; Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pemeliharaanList as $item)
                            <tr>
                                <th scope="row" class="table-cell-wrap">
                                    <strong>{{ $item->mobil->merk_model ?? '-' }}</strong>
                                    <small>{{ $item->mobil->plat_nomor ?? '-' }} &bull; {{ $item->jenis_perawatan }}</small>
                                    @if($item->keterangan_bengkel)
                                        <small class="table-cell-note">{{ $item->keterangan_bengkel }}</small>
                                    @endif
                                </th>
                                <td class="od-nowrap">
                                    <strong>Masuk: {{ $item->tanggal_masuk?->translatedFormat('d M Y') ?? '-' }}</strong>
                                    <small>Selesai: {{ $item->tanggal_selesai?->translatedFormat('d M Y') ?? 'Belum selesai' }}</small>
                                </td>
                                <td class="text-right"><strong>{{ $item->formatted_cost }}</strong></td>
                                <td>
                                    <div class="maint-actions">
                                        @if(! $item->isCompleted())
                                            <span class="badge amber">Sedang Diservis</span>
                                            <form id="selesai-{{ $item->id_pemeliharaan }}" action="{{ route('admin.pemeliharaan.complete', $item->id_pemeliharaan) }}" method="POST" class="maint-complete" aria-label="Tandai selesai servis {{ $item->jenis_perawatan }}">
                                                @csrf
                                                @method('PUT')
                                                <div class="maint-complete-fields">
                                                    <label>
                                                        <span>Tgl selesai</span>
                                                        <input name="tanggal_selesai" type="date" required value="{{ now()->format('Y-m-d') }}">
                                                    </label>
                                                    <label>
                                                        <span>Biaya akhir (Rp)</span>
                                                        <input name="total_biaya" type="number" min="0" step="1000" value="{{ (int) $item->total_biaya }}">
                                                    </label>
                                                </div>
                                            </form>
                                        @else
                                            <span class="badge green">Selesai</span>
                                        @endif

                                        <div class="maint-buttons">
                                            @if(! $item->isCompleted())
                                                <button type="submit" form="selesai-{{ $item->id_pemeliharaan }}" class="btn btn-primary btn-small">
                                                    <x-icon name="check" />
                                                    <span>Tandai Selesai</span>
                                                </button>
                                            @endif
                                            <button type="submit" form="hapus-{{ $item->id_pemeliharaan }}" class="btn btn-outline btn-small btn-icon" style="color:var(--red);" aria-label="Hapus catatan pemeliharaan ini" title="Hapus catatan pemeliharaan ini">
                                                <x-icon name="trash" />
                                            </button>
                                        </div>
                                    </div>

                                    <form id="hapus-{{ $item->id_pemeliharaan }}" action="{{ route('admin.pemeliharaan.destroy', $item->id_pemeliharaan) }}" method="POST" data-confirm="Hapus catatan pemeliharaan ini? Tindakan ini tidak dapat dibatalkan." hidden>
                                        @csrf
                                        @method('DELETE')
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="table-empty">Tidak ada catatan pemeliharaan yang sesuai filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <span>
                    @if($pemeliharaanList->total() > 0)
                        Menampilkan {{ $pemeliharaanList->firstItem() }}&ndash;{{ $pemeliharaanList->lastItem() }} dari {{ $pemeliharaanList->total() }} catatan
                    @else
                        0 catatan
                    @endif
                </span>
                @if($pemeliharaanList->hasPages())
                    <div class="inline-actions">
                        @if(! $pemeliharaanList->onFirstPage())
                            <a href="{{ $pemeliharaanList->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>
                        @endif
                        @if($pemeliharaanList->hasMorePages())
                            <a href="{{ $pemeliharaanList->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>
                        @endif
                    </div>
                @endif
            </div>
        </section>

        <aside class="panel sticky-panel">
            <h2 id="pemeliharaan-create-heading" style="font-size:20px; margin-bottom:12px;">Catat Pemeliharaan Baru</h2>
            <form action="{{ route('admin.pemeliharaan.store') }}" method="POST" aria-labelledby="pemeliharaan-create-heading">
                @csrf

                <div class="field">
                    <label for="id_mobil">Unit Armada <span aria-hidden="true">*</span></label>
                    <select id="id_mobil" name="id_mobil" required @error('id_mobil') aria-invalid="true" @enderror>
                        <option value="">Pilih unit</option>
                        @foreach($cars as $car)
                            <option value="{{ $car->id_mobil }}" @selected((int) old('id_mobil') === $car->id_mobil)>{{ $car->merk_model }} ({{ $car->plat_nomor }}) &mdash; {{ $car->status_ketersediaan }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="tanggal_masuk">Tanggal Masuk <span aria-hidden="true">*</span></label>
                    <input id="tanggal_masuk" name="tanggal_masuk" type="date" required value="{{ old('tanggal_masuk', now()->format('Y-m-d')) }}" @error('tanggal_masuk') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="tanggal_selesai">Tanggal Selesai (opsional)</label>
                    <input id="tanggal_selesai" name="tanggal_selesai" type="date" value="{{ old('tanggal_selesai') }}" aria-describedby="tgl-selesai-hint" @error('tanggal_selesai') aria-invalid="true" @enderror>
                    <span id="tgl-selesai-hint" class="hint">Kosongkan bila unit sedang diservis (status mobil otomatis menjadi maintenance).</span>
                </div>

                <div class="field">
                    <label for="jenis_perawatan">Jenis Perawatan <span aria-hidden="true">*</span></label>
                    <input id="jenis_perawatan" name="jenis_perawatan" type="text" maxlength="100" required value="{{ old('jenis_perawatan') }}" placeholder="Contoh: Servis Berkala 20.000 KM" @error('jenis_perawatan') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="total_biaya">Estimasi / Total Biaya (Rp) <span aria-hidden="true">*</span></label>
                    <input id="total_biaya" name="total_biaya" type="number" min="0" step="1000" required value="{{ old('total_biaya', 0) }}" @error('total_biaya') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="keterangan_bengkel">Keterangan Bengkel</label>
                    <textarea id="keterangan_bengkel" name="keterangan_bengkel" rows="3" maxlength="1000" placeholder="Nama bengkel atau rincian pekerjaan">{{ old('keterangan_bengkel') }}</textarea>
                </div>

                <button type="submit" class="btn btn-primary wfull">
                    <x-icon name="plus" />
                    <span>Simpan Jadwal Pemeliharaan</span>
                </button>
            </form>
        </aside>
    </div>
</x-layouts.staff>
