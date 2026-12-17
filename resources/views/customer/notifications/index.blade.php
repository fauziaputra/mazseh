<x-layouts.app title="Notifikasi | MAZSEH">
    <div class="container">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <span>Notifikasi</span>
            </div>
            <div class="page-title" style="display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:16px;">
                <div>
                    <h1>Notifikasi</h1>
                    <p>Pantau pembaruan pembayaran pesanan, verifikasi dokumen, dan informasi penting akun Anda.</p>
                </div>
                @if($unreadCount > 0)
                    <form action="{{ route('notifications.read-all') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-small">
                            <x-icon name="check" />
                            <span>Tandai Semua Dibaca ({{ $unreadCount }})</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <nav class="category-tabs" aria-label="Filter notifikasi" style="margin-bottom:20px;">
            <a href="{{ route('notifications.index') }}"
               class="chip {{ ! $onlyUnread ? 'active' : '' }}"
               @if(! $onlyUnread) aria-current="page" @endif>
                <span>Semua</span>
            </a>
            <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
               class="chip {{ $onlyUnread ? 'active' : '' }}"
               @if($onlyUnread) aria-current="page" @endif>
                <span>Belum Dibaca</span>
                @if($unreadCount > 0)
                    <span class="chip-count">{{ $unreadCount }}</span>
                @endif
            </a>
        </nav>

        <section class="panel" style="margin-bottom:var(--s7);">
            <div class="od-stack" style="--od-gap:12px;">
                @forelse($notifications as $notif)
                    @php
                        $data = is_array($notif->data) ? $notif->data : [];
                        $level = (string) ($data['level'] ?? 'info');
                        $badgeClass = match ($level) {
                            'success' => 'green',
                            'warning' => 'amber',
                            'error' => 'red',
                            default => 'blue',
                        };
                        $levelLabel = filled($data['level_label'] ?? null)
                            ? (string) $data['level_label']
                            : match ($level) {
                                'success' => 'Disetujui',
                                'warning' => 'Perlu Tindakan',
                                'error' => 'Ditolak',
                                default => 'Info',
                            };
                    @endphp
                    <article class="notif-card {{ $notif->unread() ? 'is-unread' : '' }}">
                        <div class="notif-card-main">
                            <div class="inline-actions" style="gap:8px; margin-bottom:6px;">
                                <span class="badge {{ $badgeClass }}">{{ $levelLabel }}</span>
                                @if($notif->unread())
                                    <span class="badge blue">Baru</span>
                                @endif
                                <small class="muted">{{ $notif->created_at?->translatedFormat('d M Y, H:i') }} ({{ $notif->created_at?->diffForHumans() }})</small>
                            </div>
                            <h2 style="font-size:16px; margin-bottom:4px;">{{ $data['title'] ?? 'Notifikasi' }}</h2>
                            <p class="small muted">{{ $data['message'] ?? '-' }}</p>
                        </div>

                        <div class="inline-actions" style="flex:none;">
                            @if(! empty($data['url']))
                                <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="open" value="1">
                                    <button type="submit" class="btn btn-primary btn-small">{{ $data['action_label'] ?? 'Buka' }}</button>
                                </form>
                            @endif

                            @if($notif->unread())
                                <form action="{{ route('notifications.read', $notif->id) }}" method="POST">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-small">Tandai Dibaca</button>
                                </form>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="table-empty" style="padding:32px 16px;">
                        <x-icon name="bell" />
                        <span>{{ $onlyUnread ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi untuk akun Anda.' }}</span>
                    </div>
                @endforelse
            </div>

            @if($notifications->hasPages())
                <div class="table-footer" style="margin-top:20px; padding-inline:0;">
                    <span>Menampilkan {{ $notifications->firstItem() }}&ndash;{{ $notifications->lastItem() }} dari {{ $notifications->total() }} notifikasi</span>
                    <div class="inline-actions">
                        @if(! $notifications->onFirstPage())
                            <a href="{{ $notifications->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya">
                                <x-icon name="back" />
                            </a>
                        @endif
                        @if($notifications->hasMorePages())
                            <a href="{{ $notifications->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya">
                                <x-icon name="arrow" />
                            </a>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>
</x-layouts.app>
