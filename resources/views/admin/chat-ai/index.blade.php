<x-layouts.staff title="Monitoring Sesi Chat AI" heading="Monitoring Chat AI">
    @php
        $statusSesi = (string) request()->query('status_sesi', '');
        $search = trim((string) request()->query('q', ''));
    @endphp

    <div class="page-title">
        <div>
            <h1>Monitoring Sesi Chat AI</h1>
            <p>Pantau kualitas jawaban asisten AI dan sesi pelanggan yang dialihkan ke WhatsApp.</p>
        </div>
    </div>

    <section class="stats-grid" aria-label="Statistik sesi chat AI">
        <div class="stat-card">
            <div class="stat-label"><span>Total Sesi Chat</span><x-icon name="spark" /></div>
            <span class="stat-value">{{ $stats['total'] ?? 0 }}</span>
            <span class="stat-note">Seluruh percakapan tercatat</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Diselesaikan AI</span><x-icon name="check" /></div>
            <span class="stat-value">{{ $stats['diselesaikan_ai'] ?? 0 }}</span>
            <span class="stat-note">Terjawab otomatis oleh chatbot</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Dialihkan ke WA</span><x-icon name="phone" /></div>
            <span class="stat-value">{{ $stats['dialihkan_ke_wa'] ?? 0 }}</span>
            <span class="stat-note">Memerlukan tindak lanjut admin</span>
        </div>
    </section>

    <section class="table-panel">
        <search>
            <form class="table-tools" action="{{ route('admin.chat-ai.index') }}" method="GET" aria-label="Filter riwayat sesi chat AI">
                <div class="search-field">
                    <x-icon name="search" />
                    <label for="chat-search" class="sr-only">Cari pesan pelanggan atau balasan AI</label>
                    <input id="chat-search" name="q" type="search" value="{{ $search }}" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="Cari pesan pelanggan atau balasan AI">
                </div>
                <div class="inline-actions">
                    <label for="chat-status" class="sr-only">Filter status sesi</label>
                    <select id="chat-status" name="status_sesi">
                        <option value="">Semua status</option>
                        <option value="diselesaikan_ai" @selected($statusSesi === 'diselesaikan_ai')>Diselesaikan AI</option>
                        <option value="dialihkan_ke_wa" @selected($statusSesi === 'dialihkan_ke_wa')>Dialihkan ke WA</option>
                    </select>
                    <button type="submit" class="btn btn-dark">
                        <x-icon name="search" />
                        <span>Terapkan</span>
                    </button>
                    @if($statusSesi !== '' || $search !== '')
                        <a href="{{ route('admin.chat-ai.index') }}" class="btn btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </search>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar sesi percakapan chatbot AI">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Pelanggan</th>
                        <th scope="col">Pesan Pelanggan</th>
                        <th scope="col">Balasan AI</th>
                        <th scope="col">Status Sesi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($chatSessions as $session)
                        <tr>
                            <th scope="row" class="od-nowrap">{{ $session->waktu_sesi?->translatedFormat('d M Y, H:i') ?? '-' }}</th>
                            <td>
                                <strong>{{ $session->user->name ?? 'Tamu' }}</strong>
                                @if($session->user)
                                    <small>{{ $session->user->email }}</small>
                                @endif
                            </td>
                            <td>{{ $session->pesan_pelanggan }}</td>
                            <td>{{ $session->balasan_ai }}</td>
                            <td>
                                <span class="badge {{ $session->status_sesi === 'diselesaikan_ai' ? 'green' : 'amber' }}">
                                    {{ $session->status_sesi === 'diselesaikan_ai' ? 'Diselesaikan AI' : 'Dialihkan ke WA' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty">Tidak ada sesi chat AI yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($chatSessions->total() > 0)
                    Menampilkan {{ $chatSessions->firstItem() }}&ndash;{{ $chatSessions->lastItem() }} dari {{ $chatSessions->total() }} sesi
                @else
                    0 sesi
                @endif
            </span>
            @if($chatSessions->hasPages())
                <div class="inline-actions">
                    @if(! $chatSessions->onFirstPage())
                        <a href="{{ $chatSessions->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>
                    @endif
                    @if($chatSessions->hasMorePages())
                        <a href="{{ $chatSessions->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>
                    @endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
