<x-layouts.staff title="Tambah Pengguna" heading="Tambah Pengguna">
    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('admin.users.index') }}">Manajemen Pengguna</a>
        <x-icon name="chevron" />
        <span>Tambah Pengguna</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Tambah Akun Pengguna Baru</h1>
            <p>Buat akun baru untuk staf Admin, Kasir, atau Pelanggan.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form action="{{ route('admin.users.store') }}" method="POST" class="two-col" aria-label="Form tambah akun pengguna">
        @csrf

        <section class="panel">
            <h2 class="panel-title" style="font-size:20px;">Informasi Akun</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="name">Nama Lengkap <span aria-hidden="true">*</span></label>
                    <input id="name" name="name" type="text" maxlength="100" required autocomplete="name" value="{{ old('name') }}" @error('name') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="email">Alamat Email <span aria-hidden="true">*</span></label>
                    <input id="email" name="email" type="email" maxlength="255" required autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('email') }}" @error('email') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="role">Peran <span aria-hidden="true">*</span></label>
                    <select id="role" name="role" required>
                        @foreach(['pelanggan' => 'Pelanggan', 'kasir' => 'Kasir', 'admin' => 'Admin'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('role', 'pelanggan') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="field">
                    <label for="password">Kata Sandi <span aria-hidden="true">*</span></label>
                    <div class="password-field">
                        <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password" aria-describedby="password-hint" @error('password') aria-invalid="true" @enderror>
                        <x-password-toggle for="password" />
                    </div>
                    <span id="password-hint" class="hint">Minimal 8 karakter.</span>
                </div>

                <div class="field">
                    <label for="password_confirmation">Konfirmasi Kata Sandi <span aria-hidden="true">*</span></label>
                    <div class="password-field">
                        <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" required autocomplete="new-password">
                        <x-password-toggle for="password_confirmation" />
                    </div>
                </div>

                <div class="field">
                    <label for="phone">Nomor Telepon</label>
                    <input id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" value="{{ old('phone') }}">
                </div>

                <div class="field">
                    <label for="city">Kota</label>
                    <input id="city" name="city" type="text" maxlength="50" autocomplete="address-level2" value="{{ old('city') }}">
                </div>

                <div class="field full">
                    <label for="sim_number">Nomor SIM</label>
                    <input id="sim_number" name="sim_number" type="text" maxlength="50" autocorrect="off" spellcheck="false" value="{{ old('sim_number') }}">
                </div>

                <div class="field full">
                    <label for="address">Alamat</label>
                    <textarea id="address" name="address" rows="3" maxlength="500" autocomplete="street-address">{{ old('address') }}</textarea>
                </div>
            </div>
        </section>

        <aside class="panel sticky-panel">
            <h3>Simpan Akun</h3>
            <p class="small muted spaced">Pengguna dapat langsung masuk menggunakan email dan kata sandi yang didaftarkan.</p>
            <button type="submit" class="btn btn-primary wfull" style="margin-top:16px;">
                <x-icon name="check" />
                <span>Buat Akun Pengguna</span>
            </button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost wfull" style="margin-top:8px;">Batal</a>
        </aside>
    </form>
</x-layouts.staff>
