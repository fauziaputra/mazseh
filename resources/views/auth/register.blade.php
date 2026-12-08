<x-auth-shell
    title="Daftar Akun | MAZSEH"
    heading="Buat akun MAZSEH"
    intro="Cukup sekali. Setelah itu tinggal pilih mobil dan tanggal."
>
    @error('consent')
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $message }}</span>
        </div>
    @enderror

    <form action="{{ route('register.post') }}" method="POST">
        @csrf
        <div class="auth-pair">
            <x-auth-field name="name" label="Nama lengkap" autocomplete="name" maxlength="80" />
            <x-auth-field name="phone" label="Nomor WhatsApp" type="tel" autocomplete="tel" minlength="8" maxlength="20" />
        </div>
        <x-auth-field name="email" label="Alamat email" type="email" autocomplete="email" maxlength="255" />
        <div class="auth-pair">
            <x-auth-field name="password" label="Kata sandi" type="password" hint="Min. 8 karakter, huruf + angka" autocomplete="new-password" minlength="8" maxlength="255" />
            <x-auth-field name="password_confirmation" label="Ulangi kata sandi" type="password" autocomplete="new-password" minlength="8" maxlength="255" />
        </div>

        <label class="auth-check">
            <input type="checkbox" name="consent" required {{ old('consent') ? 'checked' : '' }}>
            <span>Saya menyetujui <a href="{{ route('terms') }}" target="_blank" class="auth-link">syarat & ketentuan</a> serta <a href="{{ route('privacy') }}" target="_blank" class="auth-link">kebijakan privasi</a> MAZSEH.</span>
        </label>

        <button type="submit" class="btn btn-primary wfull">Buat Akun</button>
    </form>

</x-auth-shell>
