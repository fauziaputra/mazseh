<x-layouts.staff title="Katalog Armada" heading="Katalog Armada">
    @php
        $status = (string) request()->query('status', '');
        $idKategori = (string) request()->query('id_kategori', '');
        $search = trim((string) request()->query('q', ''));
        $statuses = [
            'tersedia' => 'Tersedia',
            'disewakan' => 'Disewakan',
            'maintenance' => 'Maintenance',
        ];
    @endphp

    <div class="page-title">
        <div>
            <h1>Katalog Armada Mobil</h1>
            <p>Kelola unit kendaraan, tarif harian, ketersediaan, dan penguncian versi optimistik.</p>
        </div>
        <a href="{{ route('admin.mobil.create') }}" class="btn btn-primary">
            <x-icon name="plus" />
            <span>Tambah Unit</span>
        </a>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <section class="table-panel">
        <search>
            <form class="table-tools" action="{{ route('admin.mobil.index') }}" method="GET" aria-label="Filter dan cari armada">
                <div class="search-field">
                    <x-icon name="search" />
                    <label for="mobil-search" class="sr-only">Cari merk/model atau plat nomor</label>
                    <input id="mobil-search" name="q" type="search" value="{{ $search }}" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="Merk/model atau plat nomor">
                </div>
                <div class="inline-actions">
                    <label for="mobil-status" class="sr-only">Filter status</label>
                    <select id="mobil-status" name="status">
                        <option value="">Semua status</option>
                        @foreach($statuses as $key => $label)
                            <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <label for="mobil-kategori" class="sr-only">Filter kategori</label>
                    <select id="mobil-kategori" name="id_kategori">
                        <option value="">Semua kategori</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat->id_kategori }}" @selected((string) $cat->id_kategori === $idKategori)>{{ $cat->nama_kategori }}</option>
                        @endforeach
                    </select>

                    <button type="submit" class="btn btn-dark">
                        <x-icon name="search" />
                        <span>Terapkan</span>
                    </button>
                    @if($status !== '' || $idKategori !== '' || $search !== '')
                        <a href="{{ route('admin.mobil.index') }}" class="btn btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </search>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar unit armada">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Unit</th>
                        <th scope="col">Kategori &amp; Spesifikasi</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="text-right">Tarif /Hari</th>
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cars as $car)
                        <tr>
                            <th scope="row">
                                <div class="table-car">
                                    <img src="{{ asset(ltrim((string) ($car->foto_mobil ?? '/assets/avanza.webp'), '/')) }}" width="72" height="48" alt="" loading="lazy">
                                    <div>
                                        <strong>{{ $car->merk_model }}</strong>
                                        <small>{{ $car->plat_nomor }} &bull; {{ $car->tahun }} &bull; {{ $car->kota }} &bull; v{{ $car->versi }}</small>
                                    </div>
                                </div>
                            </th>
                            <td>
                                <strong>{{ $car->kategori->nama_kategori ?? '-' }}</strong>
                                <small>{{ $car->transmisi }} &bull; {{ $car->jumlah_kursi }} kursi &bull; {{ $car->bahan_bakar }}</small>
                            </td>
                            <td>
                                <span class="badge {{ ['tersedia' => 'green', 'disewakan' => 'blue', 'maintenance' => 'amber'][$car->status_ketersediaan] ?? '' }}">
                                    {{ $statuses[$car->status_ketersediaan] ?? $car->status_ketersediaan }}
                                </span>
                            </td>
                            <td class="text-right"><strong>{{ $car->formatted_price }}</strong></td>
                            <td class="text-right">
                                <div class="inline-actions" style="justify-content:flex-end;">
                                    <a href="{{ route('admin.mobil.edit', $car->id_mobil) }}" class="btn btn-outline btn-small btn-icon" aria-label="Ubah {{ $car->merk_model }}" title="Ubah {{ $car->merk_model }}">
                                        <x-icon name="edit" />
                                    </a>
                                    <form action="{{ route('admin.mobil.destroy', $car->id_mobil) }}" method="POST" data-confirm="Hapus unit {{ $car->merk_model }}? Tindakan ini tidak dapat dibatalkan." aria-label="Hapus unit {{ $car->merk_model }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline btn-small btn-icon" style="color:var(--red);" aria-label="Hapus unit {{ $car->merk_model }}" title="Hapus unit {{ $car->merk_model }}">
                                            <x-icon name="trash" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty">Tidak ada unit armada yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($cars->total() > 0)
                    Menampilkan {{ $cars->firstItem() }}&ndash;{{ $cars->lastItem() }} dari {{ $cars->total() }} unit
                @else
                    0 unit
                @endif
            </span>
            @if($cars->hasPages())
                <div class="inline-actions">
                    @if(! $cars->onFirstPage())
                        <a href="{{ $cars->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>
                    @endif
                    @if($cars->hasMorePages())
                        <a href="{{ $cars->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>
                    @endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
