@props(['title' => 'Panel Kasir', 'heading' => 'Panel Kasir'])

@php
    /** @var \App\Models\User $staff */
    $staff = Auth::user();
    $awaitingVerificationCount = \App\Models\Pembayaran::awaitingVerification()->count();
    $pendingRefundCount = \App\Models\Pembayaran::where('status_refund', 'menunggu_proses')->count();
    $isAdminArea = request()->routeIs('admin.*') || (request()->routeIs('staff.*') && $staff->hasRole('admin'));
    $panelName = $isAdminArea ? 'Admin' : 'Kasir';
    $pendingDocumentCount = \App\Models\DocumentPelanggan::where('status_verifikasi', 'menunggu_validasi')->count();
    $unreadContactCount = $staff->hasRole('admin') && \Illuminate\Support\Facades\Schema::hasTable('pesan_kontak')
        ? \App\Models\PesanKontak::unread()->count()
        : 0;
@endphp

<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f172a">
    <x-brand-icons />
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} | {{ $panelName }} MAZSEH</title>

    <link rel="preload" href="{{ asset('assets/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/mazseh.css') }}?v={{ filemtime(public_path('css/mazseh.css')) }}">
    @stack('styles')
</head>
<body data-layout="staff">
    <a class="skip-link" href="#main">Lewati ke konten utama</a>

    <div class="workspace">
        <aside class="sidebar" id="kasir-sidebar" aria-label="Navigasi panel staf">
            <a class="brand" data-swap="brand" href="{{ route($isAdminArea ? 'admin.dashboard' : 'kasir.dashboard') }}">
                <x-brand-symbol />
                <div>
                    <span class="brand-name">MAZ<span>SEH</span></span>
                    <span class="brand-caption">PANEL {{ strtoupper($panelName) }}</span>
                </div>
            </a>

            <nav class="sidebar-nav" data-swap="nav">
                @if($staff->hasRole('admin'))
                    <span class="workspace-label">ADMIN</span>
                    @foreach([
                        ['admin.dashboard', ['admin.dashboard'], 'dashboard', 'Dashboard', 0, ''],
                        ['admin.mobil.index', ['admin.mobil.*', 'admin.cars.*'], 'car', 'Armada', 0, ''],
                        ['admin.kategori.index', ['admin.kategori.*'], 'folder', 'Kategori', 0, ''],
                        ['admin.pemeliharaan.index', ['admin.pemeliharaan.*'], 'wrench', 'Pemeliharaan', 0, ''],
                        ['admin.users.index', ['admin.users.*'], 'users', 'Pengguna', $pendingDocumentCount, 'dokumen menunggu verifikasi'],
                        ['admin.laporan.index', ['admin.laporan.*'], 'receipt', 'Laporan', 0, ''],
                        ['admin.logs.index', ['admin.logs.*'], 'shield', 'Audit Log', 0, ''],
                        ['admin.chat-ai.index', ['admin.chat-ai.*'], 'message', 'Maz Bot', 0, ''],
                        ['admin.pesan-kontak.index', ['admin.pesan-kontak.*'], 'mail', 'Pesan Masuk', $unreadContactCount, 'pesan masuk belum dibaca'],
                    ] as [$routeName, $patterns, $icon, $label, $count, $countLabel])
                        <a href="{{ route($routeName) }}" class="sidebar-link {{ request()->routeIs(...$patterns) ? 'active' : '' }}" @if(request()->routeIs(...$patterns)) aria-current="page" @endif>
                            <x-icon :name="$icon" />
                            <span>{{ $label }}</span>
                            @if($count > 0)
                                <span class="nav-count" aria-label="{{ $count }} {{ $countLabel }}">{{ $count }}</span>
                            @endif
                        </a>
                    @endforeach
                @endif

                <span class="workspace-label">KASIR</span>
                <a href="{{ route('kasir.dashboard') }}" class="sidebar-link {{ request()->routeIs('kasir.dashboard') ? 'active' : '' }}" @if(request()->routeIs('kasir.dashboard')) aria-current="page" @endif>
                    <x-icon name="dashboard" />
                    <span>Ringkasan</span>
                </a>
                <a href="{{ route('kasir.pembayaran.index') }}" class="sidebar-link {{ request()->routeIs('kasir.pembayaran.*', 'kasir.payments.*') ? 'active' : '' }}" @if(request()->routeIs('kasir.pembayaran.*', 'kasir.payments.*')) aria-current="page" @endif>
                    <x-icon name="wallet" />
                    <span>Pembayaran</span>
                    @if($awaitingVerificationCount > 0)
                        <span class="nav-count" aria-label="{{ $awaitingVerificationCount }} menunggu verifikasi">{{ $awaitingVerificationCount }}</span>
                    @endif
                </a>
                <a href="{{ route('kasir.transaksi.index') }}" class="sidebar-link {{ request()->routeIs('kasir.transaksi.*') ? 'active' : '' }}" @if(request()->routeIs('kasir.transaksi.*')) aria-current="page" @endif>
                    <x-icon name="calendar" />
                    <span>Booking</span>
                </a>
                <a href="{{ route('kasir.refund.index') }}" class="sidebar-link {{ request()->routeIs('kasir.refund.*') ? 'active' : '' }}" @if(request()->routeIs('kasir.refund.*')) aria-current="page" @endif>
                    <x-icon name="refund" />
                    <span>Refund</span>
                    @if($pendingRefundCount > 0)
                        <span class="nav-count" aria-label="{{ $pendingRefundCount }} refund menunggu proses">{{ $pendingRefundCount }}</span>
                    @endif
                </a>
                <a href="{{ route('kasir.dokumen.index') }}" class="sidebar-link {{ request()->routeIs('kasir.dokumen.*') ? 'active' : '' }}" @if(request()->routeIs('kasir.dokumen.*')) aria-current="page" @endif>
                    <x-icon name="file-check" />
                    <span>Dokumen</span>
                    @if($pendingDocumentCount > 0)
                        <span class="nav-count" aria-label="{{ $pendingDocumentCount }} dokumen menunggu validasi">{{ $pendingDocumentCount }}</span>
                    @endif
                </a>

                <span class="workspace-label">AKUN</span>
                <a href="{{ route('staff.settings.edit') }}" class="sidebar-link {{ request()->routeIs('staff.settings.*') ? 'active' : '' }}" @if(request()->routeIs('staff.settings.*')) aria-current="page" @endif>
                    <x-icon name="gear" />
                    <span>Pengaturan</span>
                </a>
            </nav>

            <div class="sidebar-account" data-swap="account">
                <span class="avatar">{{ $staff->initials }}</span>
                <div class="grow" style="min-width:0;">
                    <strong class="od-truncate">{{ $staff->name }}</strong>
                    <small>{{ $staff->role_label }} &bull; {{ $staff->city ?? 'MAZSEH' }}</small>
                </div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="icon-btn" aria-label="Keluar akun" title="Keluar">
                        <x-icon name="logout" />
                    </button>
                </form>
            </div>
        </aside>
        <div class="sidebar-scrim" id="kasir-sidebar-scrim"></div>

        <div class="workspace-main">
            <header class="workspace-header">
                <div class="workspace-header-title">
                    <button type="button" class="icon-btn mobile-sidebar-toggle" id="kasir-sidebar-toggle" aria-label="Buka menu panel staf" aria-controls="kasir-sidebar" aria-expanded="false">
                        <x-icon name="menu" />
                    </button>
                    <span data-swap="panel">{{ $panelName }}</span>
                    <x-icon name="chevron" style="--od-icon-size:14px;" />
                    <strong style="color:var(--ink);" data-swap="heading">{{ $heading }}</strong>
                </div>
                <div class="header-actions">
                    <span class="tiny muted">{{ now()->translatedFormat('l, d F Y') }}</span>
                </div>
            </header>

            <main id="main" class="workspace-content" data-swap="main" @if(session('_flash.old')) data-flash @endif>
                @if(session('success'))
                    <div class="notice success" style="margin-bottom:24px;" role="status">
                        <x-icon name="check" />
                        <span>{{ session('success') }}</span>
                    </div>
                @endif

                @if(session('error'))
                    <div class="notice error" style="margin-bottom:24px;" role="alert">
                        <x-icon name="info" />
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                {{ $slot }}

                <p class="workspace-footer">&copy; {{ date('Y') }} MAZSEH &bull; Panel staf internal. Setiap perubahan tercatat atas nama Anda.</p>
            </main>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const sidebar = document.getElementById('kasir-sidebar');
            const scrim = document.getElementById('kasir-sidebar-scrim');
            const toggle = document.getElementById('kasir-sidebar-toggle');
            if (!sidebar || !scrim || !toggle) return;

            function setOpen(isOpen) {
                sidebar.classList.toggle('is-open', isOpen);
                scrim.classList.toggle('is-open', isOpen);
                toggle.setAttribute('aria-expanded', String(isOpen));
            }

            toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
            scrim.addEventListener('click', () => setOpen(false));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') setOpen(false);
            });
        });
    </script>
    <x-ui-actions />
    <x-date-picker />
    <x-image-compressor />
    <x-instant-navigation />
    <div id="page-scripts" data-swap="scripts">@stack('scripts')</div>
</body>
</html>
