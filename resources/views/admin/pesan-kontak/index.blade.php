<x-layouts.staff title="Pesan Masuk" heading="Pesan Masuk">
    @php
        $status = (string) request()->query('status', '');
        $topik = (string) request()->query('topik', '');
        $search = trim((string) request()->query('q', ''));
    @endphp

    <div class="page-title">
        <div>
            <h1>Pesan Masuk</h1>
            <p>Kelola dan tindak lanjuti pesan yang dikirim pengunjung melalui halaman Hubungi Kami.</p>
        </div>
    </div>

    @if($errors->any())
        <div class="notice error error-summary" role="alert">
            <x-icon name="info" />
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <section class="stats-grid" aria-label="Statistik pesan masuk">
        <div class="stat-card">
            <div class="stat-label"><span>Total Pesan</span><x-icon name="mail" /></div>
            <span class="stat-value">{{ $stats['total'] ?? 0 }}</span>
            <span class="stat-note">{{ $stats['dibaca'] ?? 0 }} pesan berstatus dibaca</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Belum Dibaca</span><x-icon name="bell" /></div>
            <span class="stat-value">{{ $stats['baru'] ?? 0 }}</span>
            <span class="stat-note">Menunggu peninjauan admin</span>
        </div>
        <div class="stat-card">
            <div class="stat-label"><span>Selesai Ditangani</span><x-icon name="check" /></div>
            <span class="stat-value">{{ $stats['selesai'] ?? 0 }}</span>
            <span class="stat-note">Sudah selesai ditindaklanjuti</span>
        </div>
    </section>

    <section class="table-panel">
        <search>
            <form class="table-tools" action="{{ route('admin.pesan-kontak.index') }}" method="GET" aria-label="Filter pesan kontak masuk">
                <div class="search-field">
                    <x-icon name="search" />
                    <label for="contact-search" class="sr-only">Cari nama, email, atau isi pesan</label>
                    <input id="contact-search" name="q" type="search" value="{{ $search }}" autocorrect="off" autocapitalize="none" spellcheck="false" placeholder="Cari nama, email, atau isi pesan">
                </div>
                <div class="inline-actions">
                    <label for="contact-status-filter" class="sr-only">Filter status pesan</label>
                    <select id="contact-status-filter" name="status">
                        <option value="">Semua status</option>
                        <option value="baru" @selected($status === 'baru')>Baru</option>
                        <option value="dibaca" @selected($status === 'dibaca')>Dibaca</option>
                        <option value="selesai" @selected($status === 'selesai')>Selesai</option>
                    </select>
                    <label for="contact-topic-filter" class="sr-only">Filter topik pesan</label>
                    <select id="contact-topic-filter" name="topik">
                        <option value="">Semua topik</option>
                        @foreach(\App\Models\PesanKontak::ALLOWED_TOPICS as $topicOption)
                            <option value="{{ $topicOption }}" @selected($topik === $topicOption)>{{ $topicOption }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-dark">
                        <x-icon name="search" />
                        <span>Terapkan</span>
                    </button>
                    @if($status !== '' || $topik !== '' || $search !== '')
                        <a href="{{ route('admin.pesan-kontak.index') }}" class="btn btn-ghost">Reset</a>
                    @endif
                </div>
            </form>
        </search>

        <div class="table-scroll" tabindex="0" role="region" aria-label="Daftar pesan kontak masuk">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Waktu</th>
                        <th scope="col">Pengirim</th>
                        <th scope="col">Topik &amp; Pesan</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($messages as $msg)
                        <tr>
                            <th scope="row" class="od-nowrap">{{ $msg->created_at?->translatedFormat('d M Y, H:i') ?? '-' }}</th>
                            <td>
                                <strong>{{ $msg->nama }}</strong>
                                <small>
                                    <a href="mailto:{{ $msg->email }}?subject={{ rawurlencode('Re: [' . $msg->topik . '] MAZSEH') }}" style="color:var(--blue); text-decoration:underline; word-break:break-all;">{{ $msg->email }}</a>
                                </small>
                                <small>{{ $msg->user ? 'Akun terdaftar' : 'Tamu' }}</small>
                            </td>
                            <td>
                                <strong>{{ $msg->topik }}</strong>
                                <p style="margin:4px 0 0; white-space:pre-line; max-width:40ch;">{{ $msg->pesan }}</p>
                                @if(filled($msg->catatan_admin))
                                    <small style="display:block; margin-top:6px;"><strong>Catatan admin:</strong> {{ $msg->catatan_admin }}</small>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $msg->status_badge_class }}">{{ $msg->status_label }}</span>
                                @if($msg->penangan || $msg->ditangani_at)
                                    <small>
                                        {{ $msg->penangan->name ?? 'Admin' }}
                                        @if($msg->ditangani_at)
                                            &bull; {{ $msg->ditangani_at->translatedFormat('d M Y, H:i') }}
                                        @endif
                                    </small>
                                @endif
                            </td>
                            <td>
                                <form action="{{ route('admin.pesan-kontak.update-status', $msg->id_pesan) }}" method="POST" class="od-stack" style="--od-gap:6px; min-width:210px;" aria-label="Perbarui status pesan dari {{ $msg->nama }}">
                                    @csrf
                                    @method('PATCH')
                                    <label for="status-pesan-{{ $msg->id_pesan }}" class="sr-only">Status pesan dari {{ $msg->nama }}</label>
                                    <select id="status-pesan-{{ $msg->id_pesan }}" name="status" style="min-height:36px; padding:6px 10px; font-size:12px;">
                                        <option value="baru" @selected($msg->status === 'baru')>Baru</option>
                                        <option value="dibaca" @selected($msg->status === 'dibaca')>Dibaca</option>
                                        <option value="selesai" @selected($msg->status === 'selesai')>Selesai</option>
                                    </select>
                                    <label for="catatan-pesan-{{ $msg->id_pesan }}" class="sr-only">Catatan admin untuk pesan dari {{ $msg->nama }}</label>
                                    <input id="catatan-pesan-{{ $msg->id_pesan }}" name="catatan_admin" type="text" maxlength="500" value="{{ $msg->catatan_admin }}" placeholder="Catatan admin (opsional)" style="min-height:36px; padding:6px 10px; font-size:12px;">
                                    <button type="submit" class="btn btn-outline btn-small">Simpan Status</button>
                                </form>
                                <form action="{{ route('admin.pesan-kontak.destroy', $msg->id_pesan) }}" method="POST" data-confirm="Hapus pesan kontak dari {{ $msg->nama }}? Tindakan ini tidak dapat dibatalkan." style="margin-top:8px;" aria-label="Hapus pesan dari {{ $msg->nama }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-small btn-icon" style="color:var(--red);" aria-label="Hapus pesan dari {{ $msg->nama }}" title="Hapus pesan">
                                        <x-icon name="trash" />
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="table-empty">Tidak ada pesan masuk yang sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="table-footer">
            <span>
                @if($messages->total() > 0)
                    Menampilkan {{ $messages->firstItem() }}&ndash;{{ $messages->lastItem() }} dari {{ $messages->total() }} pesan
                @else
                    0 pesan
                @endif
            </span>
            @if($messages->hasPages())
                <div class="inline-actions">
                    @if(! $messages->onFirstPage())
                        <a href="{{ $messages->previousPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="prev" aria-label="Halaman sebelumnya" title="Halaman sebelumnya"><x-icon name="back" /></a>
                    @endif
                    @if($messages->hasMorePages())
                        <a href="{{ $messages->nextPageUrl() }}" class="btn btn-outline btn-small btn-icon" rel="next" aria-label="Halaman berikutnya" title="Halaman berikutnya"><x-icon name="arrow" /></a>
                    @endif
                </div>
            @endif
        </div>
    </section>
</x-layouts.staff>
