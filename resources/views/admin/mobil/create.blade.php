<x-layouts.staff title="Tambah Unit Armada" heading="Tambah Unit Armada">
    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('admin.mobil.index') }}">Katalog Armada</a>
        <x-icon name="chevron" />
        <span>Tambah Unit</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Tambah Unit Armada Baru</h1>
            <p>Lengkapi spesifikasi, tarif harian, dan foto unit yang akan tampil di katalog pelanggan.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form action="{{ route('admin.mobil.store') }}" method="POST" enctype="multipart/form-data" class="two-col" aria-label="Form tambah unit armada">
        @csrf

        <section class="panel">
            <h2 class="panel-title" style="font-size:20px;">Spesifikasi Kendaraan</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="merk_model">Merk &amp; Model <span aria-hidden="true">*</span></label>
                    <input id="merk_model" name="merk_model" type="text" maxlength="100" required value="{{ old('merk_model') }}" placeholder="Contoh: Toyota Avanza" @error('merk_model') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="plat_nomor">Plat Nomor <span aria-hidden="true">*</span></label>
                    <input id="plat_nomor" name="plat_nomor" type="text" maxlength="20" required value="{{ old('plat_nomor') }}" autocorrect="off" spellcheck="false" placeholder="H 1234 AB" @error('plat_nomor') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="id_kategori">Kategori <span aria-hidden="true">*</span></label>
                    <select id="id_kategori" name="id_kategori" required @error('id_kategori') aria-invalid="true" @enderror>
                        <option value="">Pilih kategori</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id_kategori }}" @selected((int) old('id_kategori') === $category->id_kategori)>{{ $category->nama_kategori }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="slug">Slug URL (opsional)</label>
                    <input id="slug" name="slug" type="text" maxlength="100" value="{{ old('slug') }}" autocorrect="off" autocapitalize="none" spellcheck="false" aria-describedby="slug-hint" placeholder="Otomatis dari merk & plat" @error('slug') aria-invalid="true" @enderror>
                    <span id="slug-hint" class="hint">Kosongkan untuk membuat slug otomatis.</span>
                </div>

                <div class="field">
                    <label for="tahun">Tahun <span aria-hidden="true">*</span></label>
                    <input id="tahun" name="tahun" type="number" min="2000" max="2035" required value="{{ old('tahun', (int) date('Y')) }}" @error('tahun') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="transmisi">Transmisi <span aria-hidden="true">*</span></label>
                    <select id="transmisi" name="transmisi" required>
                        @foreach(['Otomatis', 'Manual'] as $transmission)
                            <option value="{{ $transmission }}" @selected(old('transmisi', 'Otomatis') === $transmission)>{{ $transmission }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="jumlah_kursi">Jumlah Kursi <span aria-hidden="true">*</span></label>
                    <input id="jumlah_kursi" name="jumlah_kursi" type="number" min="2" max="20" required value="{{ old('jumlah_kursi', 7) }}" @error('jumlah_kursi') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="bahan_bakar">Bahan Bakar <span aria-hidden="true">*</span></label>
                    <select id="bahan_bakar" name="bahan_bakar" required>
                        @foreach(['Bensin', 'Diesel', 'Hybrid', 'Listrik'] as $fuel)
                            <option value="{{ $fuel }}" @selected(old('bahan_bakar', 'Bensin') === $fuel)>{{ $fuel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="kota">Kota Penempatan <span aria-hidden="true">*</span></label>
                    <input id="kota" name="kota" type="text" maxlength="50" required value="{{ old('kota', 'Klaten') }}" autocomplete="address-level2" @error('kota') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="label">Label Singkat</label>
                    <input id="label" name="label" type="text" maxlength="50" value="{{ old('label') }}" placeholder="Contoh: Perjalanan keluarga">
                </div>

                <div class="field full">
                    <label for="deskripsi">Deskripsi</label>
                    <textarea id="deskripsi" name="deskripsi" rows="3" maxlength="1000">{{ old('deskripsi') }}</textarea>
                </div>

                <div class="field full">
                    <label for="fitur">Fitur</label>
                    <input id="fitur" name="fitur" type="text" value="{{ is_array(old('fitur')) ? implode(', ', old('fitur')) : old('fitur') }}" aria-describedby="fitur-hint" placeholder="AC kabin, Audio & USB, Kursi tiga baris">
                    <span id="fitur-hint" class="hint">Pisahkan setiap fitur dengan tanda koma.</span>
                </div>
            </div>
        </section>

        <aside class="panel sticky-panel">
            <h3>Tarif &amp; Status</h3>

            <div class="field spaced">
                <label for="harga_sewa">Tarif per Hari (Rp) <span aria-hidden="true">*</span></label>
                <input id="harga_sewa" name="harga_sewa" type="number" min="50000" step="1000" required value="{{ old('harga_sewa') }}" @error('harga_sewa') aria-invalid="true" @enderror>
            </div>

            <div class="field">
                <label for="status_ketersediaan">Status Ketersediaan <span aria-hidden="true">*</span></label>
                <select id="status_ketersediaan" name="status_ketersediaan" required>
                    @foreach(['tersedia' => 'Tersedia', 'disewakan' => 'Disewakan', 'maintenance' => 'Maintenance'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('status_ketersediaan', 'tersedia') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="foto_mobil">Foto Mobil</label>
                <div class="photo-preview-wrap" data-preview-wrap hidden>
                    <span class="photo-preview-badge is-new" data-preview-badge>Pratinjau foto baru</span>
                    <button type="button" class="photo-preview-reset" data-preview-reset="foto_mobil" hidden>Batal pilih</button>
                    <img id="foto_mobil-preview" alt="Pratinjau foto mobil" class="photo-preview-img" data-original-src="" hidden>
                </div>
                <input id="foto_mobil" name="foto_mobil" type="file" accept="image/*" aria-describedby="foto-hint" data-compress-image data-max-dimension="1200" data-quality="0.82" data-max-bytes="3145728" data-preserve-alpha="true" data-preview-target="#foto_mobil-preview">
                <span id="foto-hint" class="hint">JPG, PNG, atau WebP maksimal 3MB (otomatis dikonversi ke WebP).</span>
            </div>

            <button type="submit" class="btn btn-primary wfull">
                <x-icon name="check" />
                <span>Simpan Unit Armada</span>
            </button>
            <a href="{{ route('admin.mobil.index') }}" class="btn btn-ghost wfull" style="margin-top:8px;">Batal</a>
        </aside>
    </form>
</x-layouts.staff>
