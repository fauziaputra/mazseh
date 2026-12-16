<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <x-brand-icons />
    <meta name="description" content="MAZSEH - Manajemen Armada, Zona Sewa, & E-Rental Handal. Sewa mobil untuk setiap kebutuhan perjalanan Anda.">
    <title>{{ $title ?? 'MAZSEH | Sewa Mobil untuk Setiap Perjalanan' }}</title>

    <link rel="preload" href="{{ asset('assets/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/mazseh.css') }}?v={{ filemtime(public_path('css/mazseh.css')) }}">
    @stack('styles')
</head>
<body data-layout="public">
    <a class="skip-link" href="#main">Lewati ke konten utama</a>

    <x-header />

    <div data-swap="flash">
    @if(! empty($customerDocumentAlert) && ! request()->routeIs('profile.edit'))
        @php($isRejectedDoc = $customerDocumentAlert->status_verifikasi === 'ditolak')
        <div class="container" style="padding-top:20px;">
            <div class="notice {{ $isRejectedDoc ? 'error' : 'warning' }} global-doc-banner" role="alert">
                <x-icon name="bell" />
                <div class="grow">
                    <strong>{{ $isRejectedDoc ? 'Dokumen KTP & SIM Ditolak — Perlu Unggah Ulang' : 'Staf Meminta Anda Mengunggah Ulang KTP & SIM' }}</strong>
                    @if(filled($customerDocumentAlert->catatan_verifikasi))
                        <p class="small" style="color:inherit; margin-top:2px;">Alasan: {{ $customerDocumentAlert->catatan_verifikasi }}</p>
                    @endif
                </div>
                <a href="{{ route('profile.edit') }}#dokumen-identitas" class="btn btn-dark btn-small" style="flex:none;">Unggah Ulang Sekarang</a>
            </div>
        </div>
    @endif

    @if(session('success'))
        <div class="container" style="padding-top:20px;">
            <div class="notice success">
                <x-icon name="check" />
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="container" style="padding-top:20px;">
            <div class="notice error">
                <x-icon name="info" />
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    </div>

    <main id="main" data-swap="main" @if(session('_flash.old')) data-flash @endif>
        <x-bot-cue />
        {{ $slot }}
    </main>

    <x-footer />

    <x-ai-chatbot />

    <script>
        document.addEventListener('click', function(event) {
            const menuBtn = event.target.closest('#menu-toggle');
            if (menuBtn) {
                const isOpen = document.getElementById('main-nav').classList.toggle('is-open');
                menuBtn.setAttribute('aria-expanded', isOpen);
            }
        });
    </script>
    <x-ui-actions />
    <x-date-picker />
    <x-image-compressor />
    <x-instant-navigation />
    <div id="page-scripts" data-swap="scripts">@stack('scripts')</div>
</body>
</html>
