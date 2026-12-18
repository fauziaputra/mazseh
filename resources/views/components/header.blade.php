@php($isAuthPage = request()->routeIs('login', 'register', 'forgot-password', 'password.reset', 'account.inactive', 'two-factor.*'))

<header class="site-header {{ $isAuthPage ? 'is-immersive' : '' }}" data-swap="header">
    <div class="container header-inner">
        <a class="brand" href="{{ route('home') }}" aria-label="MAZSEH, ke beranda">
            <x-brand-symbol />
            <div>
                <span class="brand-name">MAZ<span>SEH</span></span>
            </div>
        </a>

        <nav class="public-nav" id="main-nav" aria-label="Navigasi utama">
            <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">Beranda</a>
            <a href="{{ route('catalog.index') }}" class="nav-link {{ request()->routeIs('catalog.*') ? 'active' : '' }}">Sewa Mobil</a>
            <a href="{{ route('about') }}" class="nav-link {{ request()->routeIs('about') ? 'active' : '' }}">Tentang Kami</a>
            <a href="{{ route('contact') }}" class="nav-link {{ request()->routeIs('contact') ? 'active' : '' }}">Kontak</a>
            @auth
                @if(Auth::user()->isAdmin() && Route::has('admin.dashboard'))
                    <a href="{{ route('admin.dashboard') }}" class="nav-link">Panel Admin</a>
                @elseif(Auth::user()->canAccessKasirPanel() && Route::has('kasir.dashboard'))
                    <a href="{{ route('kasir.dashboard') }}" class="nav-link">Panel Kasir</a>
                @else
                    <a href="{{ route('orders.index') }}" class="nav-link {{ request()->routeIs('orders.*') ? 'active' : '' }}">Pesanan Saya</a>
                @endif

                {{-- Di HP tombol keluar pindah ke menu agar header tidak melebihi layar --}}
                <form action="{{ route('logout') }}" method="POST" class="nav-logout">
                    @csrf
                    <button type="submit" class="nav-link">
                        <x-icon name="logout" />
                        <span>Keluar</span>
                    </button>
                </form>
            @endauth
        </nav>

        <div class="header-actions">
            @auth
                @if(Auth::user()->isPelanggan())
                    <button type="button"
                            class="icon-btn notif-trigger"
                            popovertarget="notif-popover"
                            aria-label="Notifikasi{{ ($unreadNotificationCount ?? 0) > 0 ? ' ('.$unreadNotificationCount.' belum dibaca)' : '' }}"
                            title="Notifikasi">
                        <x-icon name="bell" />
                        @if(($unreadNotificationCount ?? 0) > 0)
                            <span class="notif-badge" aria-hidden="true">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
                        @endif
                    </button>

                    <div id="notif-popover" popover="auto" class="notif-popover" aria-label="Notifikasi terbaru">
                        <div class="notif-head">
                            <strong>Notifikasi</strong>
                            @if(($unreadNotificationCount ?? 0) > 0)
                                <form action="{{ route('notifications.read-all') }}" method="POST">
                                    @csrf
                                    <button type="submit" class="notif-read-all">Tandai semua dibaca</button>
                                </form>
                            @endif
                        </div>

                        <div class="notif-list">
                            @forelse(($recentNotifications ?? collect()) as $notif)
                                @php($notifData = is_array($notif->data) ? $notif->data : [])
                                <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="open" value="1">
                                    <button type="submit" class="notif-item {{ $notif->unread() ? 'is-unread' : '' }}">
                                        <span class="notif-item-dot {{ $notifData['level'] ?? 'info' }}" aria-hidden="true"></span>
                                        <span class="notif-item-body">
                                            <strong>{{ $notifData['title'] ?? 'Notifikasi' }}</strong>
                                            <span>{{ Str::limit((string) ($notifData['message'] ?? ''), 110) }}</span>
                                            <small>{{ $notif->created_at?->diffForHumans() }}</small>
                                        </span>
                                    </button>
                                </form>
                            @empty
                                <div class="notif-empty">
                                    <x-icon name="bell" />
                                    <span>Belum ada notifikasi untuk Anda.</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="notif-footer">
                            <a href="{{ route('notifications.index') }}" class="text-link">Lihat semua notifikasi</a>
                        </div>
                    </div>
                @endif

                <a href="{{ Auth::user()->canAccessKasirPanel() ? route('staff.settings.edit') : route('profile.edit') }}" class="btn btn-outline account-button" style="gap:8px; position:relative;" aria-label="Akun {{ Auth::user()->name }}">
                    <x-icon name="user" />
                    <span>{{ Str::words(Auth::user()->name, 1, '') }}</span>
                    @if(! empty($customerDocumentAlert))
                        <span class="notif-dot" aria-hidden="true"></span>
                    @endif
                </a>
                <form action="{{ route('logout') }}" method="POST" class="header-logout">
                    @csrf
                    <button type="submit" class="icon-btn" aria-label="Keluar akun" title="Keluar">
                        <x-icon name="logout" />
                    </button>
                </form>
            @else
                @unless($isAuthPage)
                    <a href="{{ route('login') }}" class="btn btn-dark" data-preload>Masuk / Daftar</a>
                @endunless
            @endauth

            <button type="button" class="icon-btn mobile-menu-button" id="menu-toggle" aria-label="Buka menu navigasi" aria-expanded="false">
                <x-icon name="menu" id="menu-icon" />
            </button>
        </div>
    </div>
</header>
