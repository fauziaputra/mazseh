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
