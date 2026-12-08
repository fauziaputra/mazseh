@props(['title', 'heading', 'intro', 'tabs' => true])

<x-layouts.app :title="$title">
    <div class="auth-wrap" id="auth-wrap" data-static>
        <section class="auth-card">
            @if($tabs)
                <nav class="auth-tabs" aria-label="Masuk atau daftar">
                    @foreach(['login' => 'Masuk', 'register' => 'Daftar'] as $routeName => $label)
                        <a href="{{ route($routeName) }}" data-preload @if(request()->routeIs($routeName)) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            <h1 tabindex="-1">{{ $heading }}</h1>
            <p class="auth-intro">{{ $intro }}</p>
            {{ $slot }}
        </section>
    </div>

    @push('scripts')
    <script>
        (function () {
            const wrap = document.getElementById('auth-wrap');
            const form = wrap.querySelector('form');

            wrap.querySelectorAll('[data-reveal]').forEach(button => {
                button.addEventListener('click', () => {
                    const field = document.getElementById(button.dataset.reveal);
                    const isShown = field.type === 'password';
                    field.type = isShown ? 'text' : 'password';
                    button.textContent = isShown ? 'Tutup' : 'Lihat';
                    button.setAttribute('aria-pressed', String(isShown));
                });
            });

            wrap.querySelectorAll('.demo-btn').forEach(button => {
                button.addEventListener('click', () => {
                    document.getElementById('email').value = button.dataset.email;
                    document.getElementById('password').value = button.dataset.pass;
                });
            });

            form.addEventListener('submit', () => {
                const submit = form.querySelector('[type=submit]');
                const label = submit.textContent;
                submit.disabled = true;
                submit.textContent = 'Memproses…';
                window.addEventListener('pagehide', () => {
                    submit.disabled = false;
                    submit.textContent = label;
                }, { once: true });
            });
        })();
    </script>
    @endpush
</x-layouts.app>
