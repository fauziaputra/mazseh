<x-auth-shell
    title="Masuk Akun | MAZSEH"
    heading="Selamat datang kembali"
    intro="Masuk untuk menyewa atau memantau pesanan."
>
    @if($errors->any() && ! $errors->hasAny(['email', 'password']))
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form action="{{ route('login.post') }}" method="POST">
        @csrf
        <x-auth-field name="email" label="Alamat email" type="email" autocomplete="email" maxlength="255" />
        <x-auth-field name="password" label="Kata sandi" type="password" autocomplete="current-password" minlength="6" maxlength="255" />

        <div class="auth-options">
            <label class="auth-check">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                <span>Ingat saya</span>
            </label>
            <a href="{{ route('forgot-password') }}" class="auth-link">Lupa kata sandi?</a>
        </div>

        <button type="submit" class="btn btn-primary wfull">Masuk</button>
    </form>

    {{-- Akun demo hanya ditampilkan di lingkungan lokal agar kredensial tidak bocor di produksi --}}
    @if(app()->environment('local'))
        <div class="demo-accounts">
            <span>Isi dengan akun demo</span>
            <button type="button" class="demo-btn" data-email="pelanggan@mazseh.demo" data-pass="mazseh123">Pelanggan</button>
            <button type="button" class="demo-btn" data-email="kasir@mazseh.demo" data-pass="mazseh123">Kasir</button>
            <button type="button" class="demo-btn" data-email="admin@mazseh.demo" data-pass="mazseh123">Admin</button>
        </div>
    @endif
</x-auth-shell>
