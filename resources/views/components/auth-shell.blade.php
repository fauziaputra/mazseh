@props(['title', 'heading', 'intro', 'tabs' => true])

<x-layouts.app :title="$title">
    <div class="auth-wrap" id="auth-wrap" data-static>
        {{-- Partikel lampu kota berkelip di atas foto malam.webp. CSS murni (hanya opacity & transform), tanpa gambar atau script tambahan. --}}
        <div class="auth-particles" aria-hidden="true">
            <div class="auth-particles-frame">
                @foreach([[8.5, 26.9, 0], [18.2, 26.9, -2.1], [28.2, 27.8, -0.9], [35.2, 34.3, -3.4], [37.5, 27.1, -1.6], [43.8, 28.4, -2.8], [49.7, 27, -0.4], [59.8, 28.1, -3], [65, 27, -1.3], [70.7, 27.9, -2.4], [80.6, 27.1, -0.7], [89.7, 27.7, -3.7]] as [$x, $y, $delay])
                    <span style="--x:{{ $x }}%; --y:{{ $y }}%; --delay:{{ $delay }}s"></span>
                @endforeach
            </div>
        </div>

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

            @foreach(['success' => 'check', 'error' => 'info'] as $type => $icon)
                @if(session($type))
                    <div class="notice {{ $type }} error-summary" role="status">
                        <x-icon :name="$icon" />
                        <span>{{ session($type) }}</span>
                    </div>
                @endif
            @endforeach

            {{ $slot }}
        </section>
    </div>

    @push('scripts')
    <script>
        (function () {
            const wrap = document.getElementById('auth-wrap');
            const form = wrap.querySelector('form');

            wrap.querySelectorAll('.demo-btn').forEach(button => {
                button.addEventListener('click', () => {
                    document.getElementById('email').value = button.dataset.email;
                    document.getElementById('password').value = button.dataset.pass;
                });
            });

            if (form) {
                form.addEventListener('submit', () => {
                    const submit = form.querySelector('[type=submit]');
                    if (!submit) return;
                    const label = submit.textContent;
                    submit.disabled = true;
                    submit.textContent = 'Memproses…';
                    window.addEventListener('pagehide', () => {
                        submit.disabled = false;
                        submit.textContent = label;
                    }, { once: true });
                });
            }
        })();
    </script>
    @endpush
</x-layouts.app>
