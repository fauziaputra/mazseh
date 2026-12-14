<x-auth-shell
    title="Atur Ulang Kata Sandi | MAZSEH"
    heading="Atur ulang kata sandi"
    intro="Masukkan kata sandi baru untuk akun MAZSEH Anda."
    :tabs="false"
>
    @error('token')
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $message }}</span>
        </div>
    @enderror

    <form action="{{ route('password.update') }}" method="POST">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-auth-field name="email" label="Alamat email" type="email" :value="$email" autocomplete="email" maxlength="255" />
        <x-auth-field name="password" label="Kata sandi baru" type="password" hint="Min. 8 karakter, huruf + angka" autocomplete="new-password" minlength="8" maxlength="255" />
        <x-auth-field name="password_confirmation" label="Ulangi kata sandi baru" type="password" autocomplete="new-password" minlength="8" maxlength="255" />

        <button type="submit" class="btn btn-primary wfull">Simpan Kata Sandi Baru</button>
    </form>

    <p class="auth-switch">Ingat kata sandi Anda? <a href="{{ route('login') }}" data-preload class="auth-link">Kembali ke halaman masuk</a></p>
</x-auth-shell>
