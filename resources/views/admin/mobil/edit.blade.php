<x-layouts.staff :title="'Ubah ' . $car->merk_model" heading="Ubah Unit Armada">
    @php
        $fiturDefault = is_array($car->fitur) ? implode(', ', $car->fitur) : (string) ($car->fitur ?? '');
        $fiturValue = old('fitur', $fiturDefault);
        if (is_array($fiturValue)) {
            $fiturValue = implode(', ', $fiturValue);
        }
    @endphp

    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('admin.mobil.index') }}">Katalog Armada</a>
        <x-icon name="chevron" />
        <span>{{ $car->merk_model }}</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Ubah {{ $car->merk_model }}</h1>
            <p>Perubahan data armada dilindungi Optimistic Locking (versi saat ini: v{{ $car->versi }}).</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form action="{{ route('admin.mobil.update', $car->id_mobil) }}" method="POST" enctype="multipart/form-data" class="two-col" aria-label="Form ubah unit armada">
        @csrf
        @method('PUT')
        <input type="hidden" name="versi" value="{{ $car->versi }}">

        <section class="panel">
            <h2 class="panel-title" style="font-size:20px;">Spesifikasi Kendaraan</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="merk_model">Merk &amp; Model <span aria-hidden="true">*</span></label>
                    <input id="merk_model" name="merk_model" type="text" maxlength="100" required value="{{ old('merk_model', $car->merk_model) }}" @error('merk_model') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="plat_nomor">Plat Nomor <span aria-hidden="true">*</span></label>
                    <input id="plat_nomor" name="plat_nomor" type="text" maxlength="20" required value="{{ old('plat_nomor', $car->plat_nomor) }}" autocorrect="off" spellcheck="false" @error('plat_nomor') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="id_kategori">Kategori <span aria-hidden="true">*</span></label>
                    <select id="id_kategori" name="id_kategori" required @error('id_kategori') aria-invalid="true" @enderror>
                        @foreach($categories as $category)
                            <option value="{{ $category->id_kategori }}" @selected((int) old('id_kategori', $car->id_kategori) === $category->id_kategori)>{{ $category->nama_kategori }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="slug">Slug URL</label>
                    <input id="slug" name="slug" type="text" maxlength="100" value="{{ old('slug', $car->slug) }}" autocorrect="off" autocapitalize="none" spellcheck="false" @error('slug') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="tahun">Tahun <span aria-hidden="true">*</span></label>
                    <input id="tahun" name="tahun" type="number" min="2000" max="2035" required value="{{ old('tahun', $car->tahun) }}" @error('tahun') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="transmisi">Transmisi <span aria-hidden="true">*</span></label>
                    <select id="transmisi" name="transmisi" required>
                        @foreach(['Otomatis', 'Manual'] as $transmission)
                            <option value="{{ $transmission }}" @selected(old('transmisi', $car->transmisi) === $transmission)>{{ $transmission }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="jumlah_kursi">Jumlah Kursi <span aria-hidden="true">*</span></label>
                    <input id="jumlah_kursi" name="jumlah_kursi" type="number" min="2" max="20" required value="{{ old('jumlah_kursi', $car->jumlah_kursi) }}" @error('jumlah_kursi') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="bahan_bakar">Bahan Bakar <span aria-hidden="true">*</span></label>
                    <select id="bahan_bakar" name="bahan_bakar" required>
                        @foreach(['Bensin', 'Diesel', 'Hybrid', 'Listrik'] as $fuel)
                            <option value="{{ $fuel }}" @selected(old('bahan_bakar', $car->bahan_bakar) === $fuel)>{{ $fuel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="kota">Kota Penempatan <span aria-hidden="true">*</span></label>
                    <input id="kota" name="kota" type="text" maxlength="50" required value="{{ old('kota', $car->kota) }}" autocomplete="address-level2" @error('kota') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="label">Label Singkat</label>
                    <input id="label" name="label" type="text" maxlength="50" value="{{ old('label', $car->label) }}">
                </div>

                <div class="field full">
                    <label for="deskripsi">Deskripsi</label>
                    <textarea id="deskripsi" name="deskripsi" rows="3" maxlength="1000">{{ old('deskripsi', $car->deskripsi) }}</textarea>
                </div>

                <div class="field full">
                    <label for="fitur">Fitur</label>
                    <input id="fitur" name="fitur" type="text" value="{{ $fiturValue }}" aria-describedby="fitur-hint">
                    <span id="fitur-hint" class="hint">Pisahkan setiap fitur dengan tanda koma.</span>
                </div>
            </div>
        </section>

        <aside class="panel sticky-panel">
            <h3>Tarif &amp; Status</h3>

            <div class="field spaced">
                <label for="harga_sewa">Tarif per Hari (Rp) <span aria-hidden="true">*</span></label>
                <input id="harga_sewa" name="harga_sewa" type="number" min="50000" step="1000" required value="{{ old('harga_sewa', (int) $car->harga_sewa) }}" @error('harga_sewa') aria-invalid="true" @enderror>
            </div>

            <div class="field">
                <label for="status_ketersediaan">Status Ketersediaan <span aria-hidden="true">*</span></label>
                <select id="status_ketersediaan" name="status_ketersediaan" required>
                    @foreach(['tersedia' => 'Tersedia', 'disewakan' => 'Disewakan', 'maintenance' => 'Maintenance'] as $key => $label)
                        <option value="{{ $key }}" @selected(old('status_ketersediaan', $car->status_ketersediaan) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="foto_mobil">Foto Mobil</label>
                @php($currentPhotoUrl = $car->foto_mobil ? asset(ltrim((string) $car->foto_mobil, '/')) : '')
                <div class="photo-preview-wrap" data-preview-wrap @if($currentPhotoUrl === '') hidden @endif>
                    <span class="photo-preview-badge" data-preview-badge>Foto saat ini</span>
                    <button type="button" class="photo-preview-reset" data-preview-reset="foto_mobil" hidden>Batal pilih</button>
                    <img id="foto_mobil-preview" @if($currentPhotoUrl !== '') src="{{ $currentPhotoUrl }}" @endif alt="Foto {{ $car->merk_model }} saat ini" class="photo-preview-img" data-original-src="{{ $currentPhotoUrl }}" data-original-alt="Foto {{ $car->merk_model }} saat ini" @if($currentPhotoUrl === '') hidden @endif>
                </div>
                <input id="foto_mobil" name="foto_mobil" type="file" accept="image/*" aria-describedby="foto-hint" data-compress-image data-max-dimension="1200" data-quality="0.82" data-max-bytes="3145728" data-preserve-alpha="true" data-preview-target="#foto_mobil-preview">
                <span id="foto-hint" class="hint">Kosongkan untuk mempertahankan foto saat ini. Foto baru otomatis dikonversi ke WebP.</span>
            </div>

            <button type="submit" class="btn btn-primary wfull">
                <x-icon name="check" />
                <span>Simpan Perubahan</span>
            </button>
            <a href="{{ route('admin.mobil.index') }}" class="btn btn-ghost wfull" style="margin-top:8px;">Batal</a>
        </aside>
    </form>
</x-layouts.staff>
