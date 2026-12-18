<x-layouts.staff :title="'Ubah ' . $user->name" heading="Ubah Pengguna">
    <nav class="breadcrumbs" aria-label="Jejak halaman">
        <a href="{{ route('admin.users.index') }}">Manajemen Pengguna</a>
        <x-icon name="chevron" />
        <span>{{ $user->name }}</span>
    </nav>

    <div class="page-title">
        <div>
            <h1>Ubah Data Pengguna</h1>
            <p>Perbarui informasi akun dan peran untuk {{ $user->email }}.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form action="{{ route('admin.users.update', $user->id) }}" method="POST" class="two-col" aria-label="Form ubah akun pengguna">
        @csrf
        @method('PUT')

        <section class="panel">
            <h2 class="form-section-title">Informasi Akun</h2>
            <div class="form-grid">
                <div class="field full">
                    <label for="name">Nama Lengkap <span aria-hidden="true">*</span></label>
                    <input id="name" name="name" type="text" maxlength="100" required autocomplete="name" value="{{ old('name', $user->name) }}" @error('name') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="email">Alamat Email <span aria-hidden="true">*</span></label>
                    <input id="email" name="email" type="email" maxlength="255" required autocomplete="email" autocorrect="off" autocapitalize="none" spellcheck="false" value="{{ old('email', $user->email) }}" @error('email') aria-invalid="true" @enderror>
                </div>

                <div class="field">
                    <label for="role">Peran <span aria-hidden="true">*</span></label>
                    <select id="role" name="role" required>
                        @foreach(['pelanggan' => 'Pelanggan', 'kasir' => 'Kasir', 'admin' => 'Admin'] as $key => $label)
                            <option value="{{ $key }}" @selected(old('role', $user->role) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <hr class="rule">

            <h2 class="form-section-title">Kontak &amp; Alamat</h2>
            <div class="form-grid">
                <div class="field">
                    <label for="phone">Nomor Telepon</label>
                    <input id="phone" name="phone" type="tel" maxlength="30" autocomplete="tel" value="{{ old('phone', $user->phone) }}">
                </div>

                <div class="field">
                    <label for="city">Kota</label>
                    <input id="city" name="city" type="text" maxlength="50" autocomplete="address-level2" value="{{ old('city', $user->city) }}">
                </div>

                <div class="field full">
                    <label for="sim_number">Nomor SIM</label>
                    <input id="sim_number" name="sim_number" type="text" maxlength="50" autocorrect="off" spellcheck="false" value="{{ old('sim_number', $user->sim_number) }}">
                </div>

                <div class="field full">
                    <label for="address">Alamat</label>
                    <textarea id="address" name="address" rows="3" maxlength="500" autocomplete="street-address">{{ old('address', $user->address) }}</textarea>
                </div>
            </div>

            <hr class="rule">

            <h2 class="form-section-title">Ganti Kata Sandi</h2>
            <p id="edit-password-hint" class="form-section-hint">Opsional. Biarkan kosong bila tidak ingin mengganti kata sandi.</p>
            <div class="form-grid">
                <div class="field">
                    <label for="password">Kata Sandi Baru</label>
                    <div class="password-field">
                        <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" aria-describedby="edit-password-hint" @error('password') aria-invalid="true" @enderror>
                        <x-password-toggle for="password" />
                    </div>
                </div>

                <div class="field">
                    <label for="password_confirmation">Konfirmasi Kata Sandi Baru</label>
                    <div class="password-field">
                        <input id="password_confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password">
                        <x-password-toggle for="password_confirmation" />
                    </div>
                </div>
            </div>
        </section>

        <aside class="panel sticky-panel">
            <div class="user-cell">
                <span class="avatar">{{ $user->initials }}</span>
                <div>
                    <strong>{{ $user->name }}</strong>
                    <small class="muted" style="display:block;">{{ $user->email }}</small>
                </div>
            </div>

            <div class="spaced">
                <div class="summary-line">
                    <span>Peran</span>
                    <strong>{{ $user->role_label }}</strong>
                </div>
                <div class="summary-line">
                    <span>Status akun</span>
                    <span class="badge {{ $user->account_status_badge_class }}">{{ $user->account_status_label }}</span>
                </div>
                <div class="summary-line">
                    <span>Dokumen KTP &amp; SIM</span>
                    @if($user->dokumenPelanggan)
                        <span class="badge {{ $user->dokumenPelanggan->status_badge_class }}">{{ $user->dokumenPelanggan->status_label }}</span>
                    @else
                        <span class="badge">Belum upload</span>
                    @endif
                </div>
                @if($user->dokumenPelanggan && ! $user->dokumenPelanggan->isVerifiedWithPurgedFiles() && ($user->dokumenPelanggan->file_ktp || $user->dokumenPelanggan->file_sim))
                    <div class="cell-links" style="justify-content:flex-end;">
                        @if($user->dokumenPelanggan->file_ktp)<a href="{{ route('files.document', [$user->id, 'ktp']) }}" target="_blank" rel="noopener" class="text-link"><x-icon name="eye" /><span>KTP</span></a>@endif
                        @if($user->dokumenPelanggan->file_sim)<a href="{{ route('files.document', [$user->id, 'sim']) }}" target="_blank" rel="noopener" class="text-link"><x-icon name="eye" /><span>SIM</span></a>@endif
                    </div>
                @endif
                @if($user->dokumenPelanggan?->catatan_verifikasi)
                    <p class="tiny muted" style="margin-top:8px;">{{ $user->dokumenPelanggan->catatan_verifikasi }}</p>
                @endif
            </div>

            <hr class="rule" style="margin:20px 0;">

            <button type="submit" class="btn btn-primary wfull">
                <x-icon name="check" />
                <span>Simpan Perubahan</span>
            </button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost wfull" style="margin-top:8px;">Batal</a>
        </aside>
    </form>
</x-layouts.staff>
