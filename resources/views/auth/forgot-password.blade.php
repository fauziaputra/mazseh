<x-auth-shell
    title="Lupa Kata Sandi | MAZSEH"
    heading="Lupa kata sandi?"
    intro="Masukkan email akun Anda untuk mendapatkan instruksi pemulihan."
    :tabs="false"
>
    @if(session('status'))
        <div class="notice success error-summary" role="status">
            <x-icon name="check" />
            <span>{{ session('status') }}</span>
        </div>
    @endif

    <form action="{{ route('forgot-password.post') }}" method="POST">
        @csrf
        <x-auth-field name="email" label="Alamat email" type="email" autocomplete="email" />
        <button type="submit" class="btn btn-primary wfull">Kirim Tautan Pemulihan</button>
    </form>

    <p class="auth-switch">Ingat kata sandi Anda? <a href="{{ route('login') }}" data-preload class="auth-link">Kembali ke halaman masuk</a></p>
</x-auth-shell>
