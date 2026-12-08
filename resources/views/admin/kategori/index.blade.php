<x-layouts.staff title="Kategori Mobil" heading="Kategori Mobil">
    <div class="page-title">
        <div>
            <h1>Kategori Mobil</h1>
            <p>Kelola pengelompokan segmen armada yang tampil di katalog pelanggan.</p>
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
            <div class="panel-title">
                <div>
                    <h2 id="kategori-table-heading">Daftar Kategori</h2>
                    <p>{{ $categories->count() }} kategori terdaftar.</p>
                </div>
            </div>
            <div class="table-scroll" tabindex="0" role="region" aria-labelledby="kategori-table-heading">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Nama Kategori</th>
                            <th scope="col">Jumlah Unit</th>
                            <th scope="col">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($categories as $cat)
                            <tr>
                                <th scope="row">
                                    <form action="{{ route('admin.kategori.update', $cat->id_kategori) }}" method="POST" class="inline-actions" aria-label="Perbarui kategori {{ $cat->nama_kategori }}">
                                        @csrf
                                        @method('PUT')
                                        <label for="kategori-{{ $cat->id_kategori }}" class="sr-only">Nama kategori {{ $cat->nama_kategori }}</label>
                                        <input id="kategori-{{ $cat->id_kategori }}" name="nama_kategori" type="text" maxlength="50" required value="{{ $cat->nama_kategori }}" style="min-height:40px; max-width:220px;">
                                        <button type="submit" class="btn btn-outline btn-small">Simpan</button>
                                    </form>
                                </th>
                                <td>
                                    <span class="badge {{ $cat->mobil_count > 0 ? 'blue' : '' }}">{{ $cat->mobil_count }} unit</span>
                                </td>
                                <td>
                                    <form action="{{ route('admin.kategori.destroy', $cat->id_kategori) }}" method="POST" data-confirm="Hapus kategori {{ $cat->nama_kategori }}? Tindakan ini tidak dapat dibatalkan." aria-label="Hapus kategori {{ $cat->nama_kategori }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline btn-small btn-icon" style="color:var(--red);" aria-label="Hapus kategori {{ $cat->nama_kategori }}" title="Hapus kategori {{ $cat->nama_kategori }}">
                                            <x-icon name="trash" />
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="table-empty">Belum ada kategori mobil.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <aside class="panel sticky-panel">
            <h2 id="kategori-create-heading" style="font-size:20px; margin-bottom:12px;">Tambah Kategori Baru</h2>
            <form action="{{ route('admin.kategori.store') }}" method="POST" aria-labelledby="kategori-create-heading">
                @csrf
                <div class="field">
                    <label for="nama_kategori">Nama kategori <span aria-hidden="true">*</span></label>
                    <input
                        id="nama_kategori"
                        name="nama_kategori"
                        type="text"
                        maxlength="50"
                        required
                        value="{{ old('nama_kategori') }}"
                        placeholder="Contoh: MPV, SUV, Elektrik"
                        aria-describedby="nama-kategori-hint"
                        @error('nama_kategori') aria-invalid="true" @enderror
                    >
                    <span id="nama-kategori-hint" class="hint">Maksimal 50 karakter dan harus unik.</span>
                </div>
                <button type="submit" class="btn btn-primary wfull" style="margin-top:12px;">
                    <x-icon name="plus" />
                    <span>Simpan Kategori</span>
                </button>
            </form>
        </aside>
    </div>
</x-layouts.staff>
