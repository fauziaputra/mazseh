<x-layouts.app :title="$car->merk_model . ' | Sewa Mobil MAZSEH'">
    @php
        $isValidRange = $dateRange['is_valid'];
        $days = $dateRange['days'];
        $estimateTotal = $days !== null ? (float) $car->harga_sewa * $days : null;
        $isMaintenance = $car->status_ketersediaan === 'maintenance';
        $isAvailable = $isValidRange && $car->isAvailableForDates($start, $end);
        $isStaffViewer = (bool) Auth::user()?->canAccessKasirPanel();
        $canBook = $isValidRange && $isAvailable && ! $isMaintenance;
        $checkoutUrl = route('checkout.create', ['slug' => $car->slug, 'start' => $start, 'end' => $end]);
    @endphp

    <div class="container vehicle-detail">
        <div class="page-top">
            <div class="breadcrumbs">
                <a href="{{ route('home') }}">Beranda</a>
                <x-icon name="chevron" />
                <a href="{{ route('catalog.index', $catalogFilters + ['start' => $start, 'end' => $end]) }}">Sewa Mobil</a>
                <x-icon name="chevron" />
                <span>{{ $car->merk_model }}</span>
            </div>
            <div class="page-title">
                <h1>{{ $car->merk_model }}</h1>
                @if($car->label)
                    <p>{{ $car->label }}</p>
                @endif
            </div>
        </div>

        <div class="two-col section-small">
            <!-- Left Info Column -->
            <div>
                <div class="detail-media">
                    <img src="{{ asset($car->foto_mobil ?? 'assets/avanza.webp') }}" width="600" height="400" alt="{{ $car->merk_model }}">
                </div>

                <div class="detail-caption">
                    <p class="small">{{ $car->kategori->nama_kategori ?? 'Armada' }} &bull; {{ $car->tahun }} &bull; {{ $car->kota }}</p>
                    @if($isMaintenance)
                        <span id="detail-availability-badge" class="badge amber"><x-icon name="wrench" /> Perawatan</span>
                    @elseif(! $isValidRange)
                        <span id="detail-availability-badge" class="badge red"><x-icon name="info" /> Tanggal tidak valid</span>
                    @elseif($isAvailable)
                        <span id="detail-availability-badge" class="badge green"><x-icon name="check" /> Tersedia</span>
                    @else
                        <span id="detail-availability-badge" class="badge blue"><x-icon name="clock" /> Penuh di tanggal ini</span>
                    @endif
                </div>

                <div class="spec-grid">
                    <div class="spec-item">
                        <x-icon name="transmission" />
                        <strong>{{ $car->transmisi }}</strong>
                        <span>Transmisi</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="users" />
                        <strong>{{ $car->jumlah_kursi }} kursi</strong>
                        <span>Penumpang</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="fuel" />
                        <strong>{{ $car->bahan_bakar }}</strong>
                        <span>Bahan bakar</span>
                    </div>
                    <div class="spec-item">
                        <x-icon name="pin" />
                        <strong>{{ $car->kota }}</strong>
                        <span>Lokasi unit</span>
                    </div>
                </div>

                <div class="section-small">
                    <h3>Tentang mobil ini</h3>
                    <p class="spaced small">{{ $car->deskripsi }}</p>

                    @if(!empty($car->fitur))
                        <ul class="feature-list" style="margin-top:20px;">
                            @foreach($car->fitur as $feature)
                                <li>
                                    <x-icon name="check" />
                                    <span>{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="panel">
                    <h3>Yang perlu disiapkan</h3>
                    <p class="panel-subtitle">KTP dan SIM A yang masih berlaku, data kontak aktif, serta konfirmasi jadwal. Dokumen akan diverifikasi sebelum unit diserahterimakan.</p>
                    <a href="{{ route('terms') }}" class="text-link" style="margin-top:12px;">Baca syarat & ketentuan sewa</a>
                </div>
            </div>

            <!-- Right Sticky Booking Panel -->
            <aside class="panel sticky-panel" id="booking">
                <span class="price-label">Tarif sewa /hari</span>
                <div class="price" style="font-size:32px">{{ $car->formatted_price }}<small> /hari</small></div>
                <hr class="rule">

                <form
                    id="detail-schedule-form"
                    action="{{ route('catalog.show', ['slug' => $car->slug]) }}"
                    method="GET"
                    data-rental-range="1"
                    data-initial-start="{{ $start }}"
                    data-initial-end="{{ $end }}"
                    data-is-maintenance="{{ $isMaintenance ? '1' : '0' }}"
                    data-daily-rate="{{ (float) $car->harga_sewa }}"
                >
                    @foreach($catalogFilters as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="form-grid">
                        <div class="field">
                            <label for="detail-start">Tanggal ambil</label>
                            <input
                                id="detail-start"
                                name="start"
                                type="date"
                                value="{{ $start }}"
                                min="{{ now()->format('Y-m-d') }}"
                                data-error="detail-start-error"
                                @if($dateRange['start_error']) aria-invalid="true" aria-describedby="detail-start-error" data-server-error="{{ $dateRange['start_error'] }}" @endif
                                required
                            >
                            <p id="detail-start-error" class="form-error" @if(! $dateRange['start_error']) hidden @endif>{{ $dateRange['start_error'] }}</p>
                        </div>
                        <div class="field">
                            <label for="detail-end">Tanggal kembali</label>
                            <input
                                id="detail-end"
                                name="end"
                                type="date"
                                value="{{ $end }}"
                                min="{{ $dateRange['min_end'] }}"
                                data-base-min="{{ now()->addDay()->format('Y-m-d') }}"
                                data-error="detail-end-error"
                                @if($dateRange['end_error']) aria-invalid="true" aria-describedby="detail-end-error" data-server-error="{{ $dateRange['end_error'] }}" @endif
                                required
                            >
                            <p id="detail-end-error" class="form-error" @if(! $dateRange['end_error']) hidden @endif>{{ $dateRange['end_error'] }}</p>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-outline wfull" style="margin-bottom:16px;">Periksa Jadwal</button>
                </form>

                <div class="summary-line spaced">
                    <span>Durasi sewa</span>
                    <strong id="detail-days">{{ $days !== null ? $days . ' hari' : '-' }}</strong>
                </div>
                <div class="summary-line summary-total">
                    <span>Estimasi total</span>
                    <strong id="detail-estimate">{{ $estimateTotal !== null ? 'Rp' . number_format($estimateTotal, 0, ',', '.') : '-' }}</strong>
                </div>

                <div class="spaced">
                    @if($isMaintenance)
                        <div id="detail-availability-notice" class="notice warning">
                            <x-icon name="wrench" />
                            <span>Unit sedang dalam masa perawatan rutin. Silakan pilih unit lain.</span>
                        </div>
                    @elseif(! $isValidRange)
                        <div id="detail-availability-notice" class="notice error" role="alert">
                            <x-icon name="info" />
                            <span>{{ $dateRange['error'] }}</span>
                        </div>
                    @elseif($isAvailable)
                        <div id="detail-availability-notice" class="notice success">
                            <x-icon name="check" />
                            <span>Mobil tersedia pada rentang tanggal pilihan Anda.</span>
                        </div>
                    @else
                        <div id="detail-availability-notice" class="notice warning">
                            <x-icon name="clock" />
                            <span>Mobil sudah dipesan pada sebagian rentang tanggal ini. Coba jadwal lain.</span>
                        </div>
                    @endif
                </div>

                <div style="margin-top:20px;">
                    @if($isStaffViewer)
                        <div class="notice">
                            <x-icon name="info" />
                            <span>Anda masuk sebagai staf. Pemesanan hanya dapat dilakukan dengan akun pelanggan.</span>
                        </div>
                    @elseif($canBook)
                        <a id="detail-book-cta" href="{{ $checkoutUrl }}" class="btn btn-primary wfull" style="gap:8px;">
                            <span>Sewa Mobil Ini</span>
                            <x-icon name="arrow" />
                        </a>
                        <button id="detail-book-blocked" type="button" class="btn btn-primary wfull" disabled hidden>
                            <span id="detail-book-blocked-label">Rentang Tanggal Tidak Valid</span>
                        </button>
                    @else
                        <button id="detail-book-blocked" type="button" class="btn btn-primary wfull" disabled>
                            <span id="detail-book-blocked-label">{{ (! $isMaintenance && ! $isValidRange) ? 'Rentang Tanggal Tidak Valid' : 'Unit Tidak Tersedia' }}</span>
                        </button>
                    @endif
                </div>

                <p class="tiny muted spaced">Bahan bakar, tol, parkir, dan layanan sopir opsional dapat disesuaikan pada langkah berikutnya.</p>
            </aside>
        </div>
    </div>

    @unless($isStaffViewer)
        <div class="mobile-book-bar">
            <div>
                <span class="price">{{ $car->formatted_price }}<small> /hari</small></span>
                <span id="mobile-book-meta" class="mobile-book-meta">{{ $days !== null && $estimateTotal !== null ? $days . ' hari · Rp' . number_format($estimateTotal, 0, ',', '.') : 'Tanggal belum valid' }}</span>
            </div>
            @if($canBook)
                <a id="mobile-book-cta" href="{{ $checkoutUrl }}" class="btn btn-primary">
                    <span>Sewa Mobil Ini</span>
                    <x-icon name="arrow" />
                </a>
                <button id="mobile-book-blocked" type="button" class="btn btn-primary" disabled hidden>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @elseif(! $isMaintenance && ! $isValidRange)
                <button id="mobile-book-blocked" type="button" class="btn btn-primary" disabled>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @else
                <a id="mobile-book-cta" href="#booking" class="btn btn-outline">Ganti Tanggal</a>
                <button id="mobile-book-blocked" type="button" class="btn btn-primary" disabled hidden>
                    <span id="mobile-book-blocked-label">Tanggal Tidak Valid</span>
                </button>
            @endif
        </div>
    @endunless

    @push('scripts')
    <script>
        (function () {
            const form = document.getElementById('detail-schedule-form');
            if (!form) return;

            const badge = document.getElementById('detail-availability-badge');
            const notice = document.getElementById('detail-availability-notice');
            const daysEl = document.getElementById('detail-days');
            const estimateEl = document.getElementById('detail-estimate');
            const desktopCta = document.getElementById('detail-book-cta');
            const desktopBlocked = document.getElementById('detail-book-blocked');
            const desktopBlockedLabel = document.getElementById('detail-book-blocked-label');
            const mobileMeta = document.getElementById('mobile-book-meta');
            const mobileCta = document.getElementById('mobile-book-cta');
            const mobileBlocked = document.getElementById('mobile-book-blocked');
            const mobileBlockedLabel = document.getElementById('mobile-book-blocked-label');

            const initialStart = form.dataset.initialStart || '';
            const initialEnd = form.dataset.initialEnd || '';
            const isMaintenance = form.dataset.isMaintenance === '1';
            const dailyRate = Number(form.dataset.dailyRate || 0);
            const rupiah = new Intl.NumberFormat('id-ID');

            const initialState = {
                badgeClass: badge?.className || '',
                badgeHtml: badge?.innerHTML || '',
                noticeClass: notice?.className || '',
                noticeRole: notice?.getAttribute('role'),
                noticeHtml: notice?.innerHTML || '',
                daysText: daysEl?.textContent || '',
                estimateText: estimateEl?.textContent || '',
                mobileMetaText: mobileMeta?.textContent || '',
                desktopBlockedLabel: desktopBlockedLabel?.textContent || 'Unit Tidak Tersedia',
                mobileBlockedLabel: mobileBlockedLabel?.textContent || 'Tanggal Tidak Valid',
                desktopCtaHidden: desktopCta ? desktopCta.hidden : true,
                desktopBlockedHidden: desktopBlocked ? desktopBlocked.hidden : true,
                mobileCtaHidden: mobileCta ? mobileCta.hidden : true,
                mobileBlockedHidden: mobileBlocked ? mobileBlocked.hidden : true,
            };

            function makeInfoIcon() {
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.setAttribute('class', 'od-icon');
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-linecap', 'round');
                svg.setAttribute('stroke-linejoin', 'round');
                svg.setAttribute('aria-hidden', 'true');
                const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
                path.setAttribute('d', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0M12 11v6m0-10v1');
                svg.appendChild(path);
                return svg;
            }

            function renderStatus(el, className, text, role) {
                if (!el) return;
                el.className = className;
                if (role) el.setAttribute('role', role);
                else el.removeAttribute('role');
                el.textContent = '';
                el.appendChild(makeInfoIcon());
                const span = document.createElement('span');
                span.textContent = text;
                el.appendChild(span);
            }

            function blockBooking(desktopText, mobileText) {
                if (desktopCta) desktopCta.hidden = true;
                if (desktopBlocked) desktopBlocked.hidden = false;
                if (desktopBlockedLabel) desktopBlockedLabel.textContent = desktopText;
                if (mobileCta) mobileCta.hidden = true;
                if (mobileBlocked) mobileBlocked.hidden = false;
                if (mobileBlockedLabel) mobileBlockedLabel.textContent = mobileText;
            }

            function restoreInitial() {
                if (badge) {
                    badge.className = initialState.badgeClass;
                    badge.innerHTML = initialState.badgeHtml;
                }
                if (notice) {
                    notice.className = initialState.noticeClass;
                    if (initialState.noticeRole) notice.setAttribute('role', initialState.noticeRole);
                    else notice.removeAttribute('role');
                    notice.innerHTML = initialState.noticeHtml;
                }
                if (daysEl) daysEl.textContent = initialState.daysText;
                if (estimateEl) estimateEl.textContent = initialState.estimateText;
                if (mobileMeta) mobileMeta.textContent = initialState.mobileMetaText;
                if (desktopCta) desktopCta.hidden = initialState.desktopCtaHidden;
                if (desktopBlocked) desktopBlocked.hidden = initialState.desktopBlockedHidden;
                if (desktopBlockedLabel) desktopBlockedLabel.textContent = initialState.desktopBlockedLabel;
                if (mobileCta) mobileCta.hidden = initialState.mobileCtaHidden;
                if (mobileBlocked) mobileBlocked.hidden = initialState.mobileBlockedHidden;
                if (mobileBlockedLabel) mobileBlockedLabel.textContent = initialState.mobileBlockedLabel;
            }

            form.addEventListener('date-range:change', function (event) {
                const detail = event.detail;
                if (!detail) return;
                const matchesInitial = detail.start === initialStart && detail.end === initialEnd;

                if (matchesInitial && !detail.error) {
                    restoreInitial();
                    return;
                }

                if (!detail.valid) {
                    if (!detail.revealed) return;
                    if (daysEl) daysEl.textContent = '-';
                    if (estimateEl) estimateEl.textContent = '-';
                    if (mobileMeta) mobileMeta.textContent = 'Tanggal belum valid';
                    if (!isMaintenance) {
                        renderStatus(badge, 'badge red', 'Tanggal tidak valid', null);
                        renderStatus(notice, 'notice error', detail.error || 'Tanggal kembali harus setelah tanggal ambil (minimal 1 hari sewa).', 'alert');
                        blockBooking('Rentang Tanggal Tidak Valid', 'Tanggal Tidak Valid');
                    }
                    return;
                }

                if (matchesInitial) {
                    restoreInitial();
                    return;
                }

                const formatted = 'Rp' + rupiah.format(Math.round(dailyRate * detail.days));
                if (daysEl) daysEl.textContent = detail.days + ' hari';
                if (estimateEl) estimateEl.textContent = formatted;
                if (mobileMeta) mobileMeta.textContent = detail.days + ' hari · ' + formatted;
                if (!isMaintenance) {
                    renderStatus(badge, 'badge', 'Perlu diperiksa', null);
                    renderStatus(notice, 'notice', 'Jadwal berubah. Klik Periksa Jadwal untuk memastikan ketersediaan sebelum menyewa.', null);
                    blockBooking('Periksa Jadwal Dulu', 'Periksa Jadwal');
                }
            });
        })();
    </script>
    @endpush
</x-layouts.app>
